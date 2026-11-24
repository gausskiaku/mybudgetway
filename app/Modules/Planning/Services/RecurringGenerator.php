<?php

namespace App\Modules\Planning\Services;

use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turns recurring rules into planned entries (never into transactions).
 * Idempotent: each occurrence has a deterministic line key
 * (kind:target:member:r{rule}:{n-th occurrence in the month}), protected
 * by a unique index, so running it twice creates nothing new.
 */
class RecurringGenerator
{
    public const HORIZON_MONTHS = 12;

    public function __construct(private PlanningService $planning) {}

    /**
     * Occurrence dates of a rule between two dates (inclusive).
     *
     * @return list<CarbonImmutable>
     */
    public function occurrences(RecurringRule $rule, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $anchor = $rule->anchor_date->startOfDay();
        $end = $rule->end_date ? $rule->end_date->min($to) : $to;
        $interval = max(1, (int) $rule->interval);
        $dates = [];

        $push = function (CarbonImmutable $d) use (&$dates, $from, $end, $anchor) {
            if ($d->gte($from) && $d->lte($end) && $d->gte($anchor)) {
                $dates[] = $d;
            }
        };

        switch ($rule->frequency) {
            case 'weekly':
            case 'biweekly':
                $step = ($rule->frequency === 'weekly' ? 7 : 14) * $interval;
                // Jump close to $from without iterating over years of dates.
                $k = $from->gt($anchor) ? intdiv((int) $anchor->diffInDays($from), $step) : 0;
                for ($d = $anchor->addDays($k * $step); $d->lte($end); $d = $d->addDays($step)) {
                    $push($d);
                }
                break;

            case 'twice_monthly':
                $day = min($anchor->day, 28);
                for ($m = $from->startOfMonth(); $m->lte($end); $m = $m->addMonth()) {
                    $first = $m->setDay(min($day, $m->daysInMonth));
                    $second = $m->setDay(min($day + 15, $m->daysInMonth));
                    $push($first);
                    if ($second->ne($first)) {
                        $push($second);
                    }
                }
                break;

            default: // monthly, quarterly, annual
                $months = match ($rule->frequency) {
                    'quarterly' => 3,
                    'annual' => 12,
                    default => 1,
                } * $interval;
                for ($i = 0; ; $i++) {
                    $m = $anchor->startOfMonth()->addMonths($i * $months);
                    if ($m->gt($end)) {
                        break;
                    }
                    $push($m->setDay(min($anchor->day, $m->daysInMonth)));
                }
        }

        return $dates;
    }

    /**
     * Generates the rule's entries up to $through (default: current month + 12).
     *
     * @return int number of entries created
     */
    public function generate(RecurringRule $rule, ?CarbonImmutable $through = null): int
    {
        if ($rule->isPaused()) {
            return 0;
        }

        $workspace = Workspace::query()->findOrFail($rule->workspace_id);
        $through ??= CarbonImmutable::now()->startOfMonth()->addMonths(self::HORIZON_MONTHS)->endOfMonth();
        $from = $rule->anchor_date->max($workspace->startMonth());

        $created = 0;

        DB::transaction(function () use ($rule, $workspace, $from, $through, &$created) {
            $byMonth = [];
            foreach ($this->occurrences($rule, $from, $through) as $date) {
                $byMonth[$date->format('Y-m')][] = $date;
            }

            foreach ($byMonth as $dates) {
                foreach ($dates as $occurrence => $date) {
                    $month = $date->startOfMonth();
                    $key = PlanEntry::lineKey($rule->kind, $rule->targetId(), $rule->member_id, $rule->id, $occurrence);

                    $exists = PlanEntry::query()->withoutGlobalScopes()
                        ->where('workspace_id', $workspace->id)
                        ->whereDate('month', $month->toDateString())
                        ->where('line_key', $key)
                        ->exists();
                    if ($exists) {
                        continue;
                    }

                    $entry = new PlanEntry([
                        'month' => $month->toDateString(),
                        'kind' => $rule->kind,
                        'category_id' => $rule->kind === PlanEntry::EXPENSE ? $rule->category_id : null,
                        'income_source_id' => $rule->kind === PlanEntry::INCOME ? $rule->income_source_id : null,
                        'goal_id' => $rule->kind === PlanEntry::SAVINGS ? $rule->goal_id : null,
                        'member_id' => $rule->member_id,
                        'amount' => (string) $rule->amount,
                        'expected_date' => $date->toDateString(),
                        'recurring_rule_id' => $rule->id,
                        'occurrence' => $occurrence,
                        'status' => PlanEntry::EXPECTED,
                        'line_key' => $key,
                    ]);
                    $entry->workspace_id = $workspace->id;
                    $entry->save();
                    $this->planning->logRevision($workspace, $entry, null, (string) $rule->amount, null, 'recurring');
                    $created++;
                }
            }

            $rule->forceFill(['generated_through' => $through->toDateString()])->saveQuietly();
        });

        return $created;
    }

    /**
     * After a change to the rule (amount, frequency, pause, end), future
     * entries that are not linked to any transaction are rebuilt from
     * $fromMonth on. Past months are never modified.
     */
    public function regenerateFuture(RecurringRule $rule, CarbonImmutable $fromMonth): int
    {
        $this->deleteFuture($rule, $fromMonth);

        return $this->generate($rule->fresh());
    }

    public function deleteFuture(RecurringRule $rule, CarbonImmutable $fromMonth): void
    {
        $workspace = Workspace::query()->findOrFail($rule->workspace_id);

        PlanEntry::query()->withoutGlobalScopes()
            ->where('workspace_id', $rule->workspace_id)
            ->where('recurring_rule_id', $rule->id)
            ->whereDate('month', '>=', $fromMonth->startOfMonth()->toDateString())
            ->where('status', PlanEntry::EXPECTED)
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('transactions')
                ->whereColumn('transactions.plan_entry_id', 'plan_entries.id')->whereNull('transactions.deleted_at'))
            ->get()
            ->each(function (PlanEntry $entry) use ($workspace) {
                $this->planning->logRevision($workspace, $entry, (string) $entry->amount, null, null, 'recurring');
                $entry->delete();
            });
    }

    /**
     * Extends every active rule's horizon (scheduled daily).
     */
    public function extendAll(): int
    {
        $count = 0;
        RecurringRule::query()->withoutGlobalScopes()->whereNull('paused_at')->each(function (RecurringRule $rule) use (&$count) {
            $count += $this->generate($rule);
        });

        return $count;
    }
}
