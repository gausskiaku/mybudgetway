<?php

namespace App\Modules\Ledger\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fixed expenses to confirm: on its date, a recurring item set to "ask me"
 * waits for one tap ("Paid") instead of a typed transaction.
 */
class DueService
{
    /** A forgotten item stops being proposed after this many days. */
    public const WINDOW_DAYS = 45;

    /**
     * @return Collection<int, PlanEntry>
     */
    public function list(Workspace $workspace): Collection
    {
        if (! Installed::askConfirm()) {
            return collect();
        }
        $today = CarbonImmutable::today();

        return PlanEntry::query()->withoutGlobalScopes()->with(['recurringRule', 'category'])
            ->where('workspace_id', $workspace->id)->where('kind', PlanEntry::EXPENSE)
            ->where('status', PlanEntry::EXPECTED)->whereNull('auto_recorded_at')->where('amount', '>', 0)
            ->whereIn('recurring_rule_id', RecurringRule::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
                ->where('ask_confirm', true)->whereNull('paused_at')->select('id'))
            ->whereDate('expected_date', '<=', $today->toDateString())
            ->whereDate('expected_date', '>=', $today->subDays(self::WINDOW_DAYS)->toDateString())
            ->orderBy('expected_date')->orderBy('id')->get()
            ->reject(fn (PlanEntry $e) => self::alreadyTyped($e))->values();
    }

    /**
     * The payment was already typed by hand. One typed transaction covers one
     * occurrence only, the nearest one (four weekly 50 are not all covered by
     * a single 50).
     */
    public static function alreadyTyped(PlanEntry $entry): bool
    {
        $lines = Category::query()->withoutGlobalScopes()->where('parent_id', $entry->category_id)->pluck('id')->push($entry->category_id);
        $month = [$entry->month->startOfMonth()->toDateString(), $entry->month->endOfMonth()->toDateString()];
        $typed = Transaction::query()->withoutGlobalScopes()->where('workspace_id', $entry->workspace_id)->whereNull('deleted_at')
            ->where('type', Transaction::EXPENSE)->whereIn('category_id', $lines)->where('amount', $entry->amount)
            ->where('is_auto', false)->whereNull('recurring_rule_id')->whereBetween('occurred_on', $month)
            ->orderBy('occurred_on')->pluck('occurred_on');
        if ($typed->isEmpty()) {
            return false;
        }
        // Occurrences of this amount in the month that have no payment of their own.
        $open = PlanEntry::query()->withoutGlobalScopes()->where('workspace_id', $entry->workspace_id)->where('category_id', $entry->category_id)
            ->where('kind', PlanEntry::EXPENSE)->whereNotNull('recurring_rule_id')->whereNotNull('expected_date')->where('amount', $entry->amount)
            ->whereDate('month', $month[0])->whereNull('unpaid_at')->get()
            ->reject(fn (PlanEntry $e) => Transaction::withTrashed()->withoutGlobalScopes()->where('workspace_id', $e->workspace_id)
                ->where('recurring_rule_id', $e->recurring_rule_id)->whereDate('occurred_on', $e->expected_date->toDateString())->exists());
        foreach ($typed as $date) {
            $nearest = $open->sortBy(fn (PlanEntry $e) => abs((int) $e->expected_date->diffInDays($date, false)))->first();
            if ($nearest?->id === $entry->id) {
                return true;
            }
            $open = $open->reject(fn (PlanEntry $e) => $e->id === $nearest?->id);
        }

        return false;
    }

    /** Still owed: never settled, or settled by a payment deleted since. */
    public static function notSettled(): Closure
    {
        return fn ($q) => $q->whereNull('settled_by')->orWhereExists(fn ($t) => $t->select(DB::raw(1))->from('transactions')
            ->whereColumn('transactions.id', 'plan_entries.settled_by')->whereNotNull('transactions.deleted_at'));
    }

    public function confirm(Workspace $workspace, PlanEntry $entry, User $by, ?string $amount = null): ?Transaction
    {
        return DB::transaction(function () use ($workspace, $entry, $by, $amount) {
            // Locked: a double tap cannot pay twice.
            $fresh = PlanEntry::query()->withoutGlobalScopes()->lockForUpdate()->find($entry->id);
            $rule = $fresh?->recurringRule()->withoutGlobalScopes()->first();
            if (! $fresh || ! $rule || $fresh->kind !== PlanEntry::EXPENSE || $fresh->auto_recorded_at !== null) {
                return null;
            }
            $tx = new Transaction([
                'type' => Transaction::EXPENSE,
                'amount' => $amount ?? (string) $fresh->amount,
                'occurred_on' => $fresh->expected_date->toDateString(),
                'category_id' => $fresh->category_id,
                'member_id' => $fresh->member_id,
                'description' => $rule->targetName(),
                'recurring_rule_id' => $rule->id,
                'created_by' => $by->id,
            ]);
            $tx->workspace_id = $workspace->id;
            $tx->save();
            $fresh->forceFill(['auto_recorded_at' => now()])->saveQuietly();

            return $tx;
        });
    }

    /**
     * "Not paid": the money did not leave the account. The expense stays owed
     * (and expected by the projection) until it is paid or dropped. A payment
     * recorded automatically is taken back.
     */
    public function markUnpaid(Workspace $workspace, PlanEntry $entry): void
    {
        DB::transaction(function () use ($workspace, $entry) {
            $fresh = PlanEntry::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($entry->id);
            Transaction::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereNull('deleted_at')
                ->where('recurring_rule_id', $fresh->recurring_rule_id)->where('is_auto', true)
                ->whereDate('occurred_on', $fresh->expected_date->toDateString())->get()->each->delete();
            $fresh->forceFill(['auto_recorded_at' => now(), 'unpaid_at' => now(), 'settled_by' => null])->saveQuietly();
        });
    }

    /** The planned entry a payment recorded for a fixed expense belongs to. */
    public function entryOf(Transaction $tx): ?PlanEntry
    {
        // Paid late: the entry it settled.
        $settled = PlanEntry::query()->withoutGlobalScopes()->where('workspace_id', $tx->workspace_id)->where('settled_by', $tx->id)->first();
        if ($settled) {
            return $settled;
        }

        return $tx->recurring_rule_id === null || $tx->type !== Transaction::EXPENSE ? null
            : PlanEntry::query()->withoutGlobalScopes()->where('workspace_id', $tx->workspace_id)->where('recurring_rule_id', $tx->recurring_rule_id)
                ->where('kind', PlanEntry::EXPENSE)->whereDate('expected_date', $tx->occurred_on->toDateString())->first();
    }

    /**
     * @return Collection<int, PlanEntry> everything still owed, oldest first
     */
    public function unpaid(Workspace $workspace): Collection
    {
        return Installed::unpaid()
            ? PlanEntry::query()->withoutGlobalScopes()->with(['recurringRule', 'category'])->where('workspace_id', $workspace->id)
                ->where('kind', PlanEntry::EXPENSE)->whereNotNull('unpaid_at')->where(self::notSettled())->orderBy('expected_date')->orderBy('id')->get()
            : collect();
    }

    /** Paid late: an expense of the day it is really paid. */
    public function settle(Workspace $workspace, PlanEntry $entry, User $by, string $date, ?string $amount = null): ?Transaction
    {
        return DB::transaction(function () use ($workspace, $entry, $by, $date, $amount) {
            $fresh = PlanEntry::query()->withoutGlobalScopes()->lockForUpdate()->find($entry->id);
            if (! $fresh || $fresh->unpaid_at === null || ($fresh->settled_by !== null && Transaction::query()->withoutGlobalScopes()->whereKey($fresh->settled_by)->whereNull('deleted_at')->exists())) {
                return null;
            }
            $tx = new Transaction([
                'type' => Transaction::EXPENSE,
                'amount' => $amount ?? (string) $fresh->amount,
                'occurred_on' => $date,
                'category_id' => $fresh->category_id,
                'member_id' => $fresh->member_id,
                'description' => $fresh->recurringRule()->withoutGlobalScopes()->first()?->targetName(),
                'recurring_rule_id' => $fresh->recurring_rule_id,
                'created_by' => $by->id,
            ]);
            $tx->workspace_id = $workspace->id;
            $tx->save();
            $fresh->forceFill(['settled_by' => $tx->id])->saveQuietly();

            return $tx;
        });
    }

    /** Dropped: it will not be paid, nothing is owed any more. */
    public function drop(PlanEntry $entry): void
    {
        $entry->forceFill(['unpaid_at' => null, 'status' => PlanEntry::CANCELLED])->saveQuietly();
    }

    public function skip(PlanEntry $entry): void
    {
        $entry->forceFill(['auto_recorded_at' => now(), 'status' => PlanEntry::CANCELLED])->saveQuietly();
    }
}
