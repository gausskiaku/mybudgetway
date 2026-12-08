<?php

namespace App\Modules\Ledger\Services;

use App\Modules\Household\Services\MonthSettlementService;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Shared\Support\Installed;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * "Automatic payment" on a recurring item: on its date, the actual
 * transaction is recorded by itself (labelled "auto"), so fixed bills and
 * salaries need no manual entry. Idempotent: each planned entry is recorded
 * at most once — even if the person later edits or deletes the transaction.
 */
class AutoPayService
{
    public function run(?CarbonImmutable $today = null): int
    {
        $today ??= CarbonImmutable::today();
        $count = 0;

        RecurringRule::query()->withoutGlobalScopes()->where('auto_pay', true)->whereNull('paused_at')
            ->each(function (RecurringRule $rule) use ($today, &$count) {
                if (! in_array($rule->kind, [PlanEntry::EXPENSE, PlanEntry::INCOME], true)) {
                    return;
                }
                $workspace = Workspace::query()->find($rule->workspace_id);
                if (! $workspace) {
                    return;
                }
                $entries = PlanEntry::query()->withoutGlobalScopes()
                    ->where('workspace_id', $workspace->id)->where('recurring_rule_id', $rule->id)
                    ->where('status', PlanEntry::EXPECTED)->whereNull('auto_recorded_at')
                    ->whereDate('expected_date', '<=', $today->toDateString())
                    ->whereDate('month', '>=', $rule->anchor_date->startOfMonth()->toDateString())
                    ->get();

                foreach ($entries as $entry) {
                    // A closed month stays as it was closed: recorded once it is reopened.
                    if (Installed::settlement() && MonthSettlementService::isLocked($workspace->id, $entry->expected_date->toDateString())) {
                        continue;
                    }
                    app(CurrentWorkspace::class)->runAs($workspace, function () use ($workspace, $rule, $entry, &$count) {
                        DB::transaction(function () use ($workspace, $rule, $entry, &$count) {
                            // Locked so two runs at the same time cannot both record it.
                            $fresh = PlanEntry::query()->withoutGlobalScopes()->lockForUpdate()->find($entry->id);
                            if (! $fresh || $fresh->auto_recorded_at !== null
                                // Typed by hand this month already (same line, same amount): never paid twice.
                                || ($fresh->kind === PlanEntry::EXPENSE && DueService::alreadyTyped($fresh))
                                || Transaction::withTrashed()->withoutGlobalScopes()->where('plan_entry_id', $entry->id)->exists()) {
                                $fresh?->forceFill(['auto_recorded_at' => now()])->saveQuietly();

                                return;
                            }

                            $tx = new Transaction([
                                'type' => $rule->kind === PlanEntry::INCOME ? Transaction::INCOME : Transaction::EXPENSE,
                                'amount' => (string) $entry->amount,
                                'occurred_on' => $entry->expected_date->toDateString(),
                                'category_id' => $rule->kind === PlanEntry::EXPENSE ? $rule->category_id : null,
                                'member_id' => $entry->member_id,
                                'description' => $rule->targetName(),
                                'plan_entry_id' => $rule->kind === PlanEntry::INCOME ? $entry->id : null,
                                'recurring_rule_id' => $rule->id,
                                'created_by' => $rule->created_by,
                                'is_auto' => true,
                            ]);
                            $tx->workspace_id = $workspace->id;
                            $tx->save();
                            TransactionService::markReview($workspace, $tx->occurred_on->toDateString());

                            $fresh->forceFill([
                                'auto_recorded_at' => now(),
                                'status' => $rule->kind === PlanEntry::INCOME ? PlanEntry::RECEIVED : $fresh->status,
                            ])->saveQuietly();
                            $count++;
                        });
                    });
                }
            });

        return $count;
    }
}
