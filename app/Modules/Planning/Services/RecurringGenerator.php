<?php

namespace App\Modules\Planning\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turns recurring rules into planned entries (never into transactions).
 * Idempotent: each occurrence has a deterministic line key
 * (kind:target:member:r{rule}:{n-th occurrence in the month}), protected
 * by a unique index, so running it twice creates nothing new.
 */
class RecurringGenerator
{
    /** Months generated ahead of the current month (extended daily by the scheduler). */
    public const HORIZON_MONTHS = 24;

    public const REPLACE = 'replace';

    public const ADD = 'add';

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
                // Two days of the month, the last day included (15 and 30 gives 15 and 28 in February).
                [$one, $two] = self::twiceDays($anchor->day, $rule->second_day);
                for ($m = $from->startOfMonth(); $m->lte($end); $m = $m->addMonth()) {
                    $first = $m->setDay(min($one, $m->daysInMonth));
                    $second = $m->setDay(min($two, $m->daysInMonth));
                    if ($second->eq($first)) {
                        $first = $second->subDay(); // 28 and 30 in February: still two pays
                    }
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
     * The two pay days, in order: the one typed, or fifteen days apart.
     *
     * @return array{0: int, 1: int}
     */
    public static function twiceDays(int $day, ?int $second = null): array
    {
        $other = $second && $second !== $day ? $second : ($day === 31 ? 15 : ($day > 15 ? $day - 15 : $day + 15));

        return [min($day, $other), max($day, $other)];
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
            // Already paid (automatic or one tap): rebuilding it would ask to pay it twice.
            ->whereNull('auto_recorded_at')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('transactions')
                ->whereColumn('transactions.plan_entry_id', 'plan_entries.id')->whereNull('transactions.deleted_at'))
            ->get()
            ->each(function (PlanEntry $entry) use ($workspace) {
                $this->planning->logRevision($workspace, $entry, (string) $entry->amount, null, null, 'recurring');
                $entry->delete();
            });
    }

    /**
     * Entries of the same line (same kind and target, shared or for the same
     * member) already planned in the months the rule would generate, from
     * $fromMonth on: manual amounts, or entries of another recurring item
     * (e.g. one created by the onboarding). A new rule would otherwise count
     * them twice.
     *
     * @return Collection<int, PlanEntry>
     */
    public function manualConflicts(RecurringRule $rule, ?CarbonImmutable $fromMonth = null): Collection
    {
        $workspace = Workspace::query()->findOrFail($rule->workspace_id);
        $from = $rule->anchor_date->startOfMonth()->max($workspace->startMonth())->max($fromMonth ?? $workspace->startMonth());
        $through = CarbonImmutable::now()->startOfMonth()->addMonths(self::HORIZON_MONTHS)->endOfMonth();
        $months = collect($this->occurrences($rule, $from, $through))->map(fn ($d) => $d->startOfMonth()->toDateString())->unique()->values()->all();
        if ($months === []) {
            return collect();
        }
        $column = match ($rule->kind) {
            PlanEntry::INCOME => 'income_source_id',
            PlanEntry::SAVINGS => 'goal_id',
            default => 'category_id',
        };

        return PlanEntry::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->where('kind', $rule->kind)
            ->where($column, $rule->targetId())
            ->where(fn ($q) => $q->whereNull('member_id')->when($rule->member_id, fn ($q) => $q->orWhere('member_id', $rule->member_id)))
            ->when($rule->exists, fn ($q) => $q->where(fn ($q) => $q->whereNull('recurring_rule_id')->orWhere('recurring_rule_id', '!=', $rule->id)))
            ->whereIn(DB::raw('DATE(month)'), $months)
            ->where('amount', '>', 0)
            ->orderBy('month')
            ->get();
    }

    /**
     * "Replace the existing planned amount": manual entries are removed (each
     * with a revision) and another recurring item on the same line ends just
     * before, so this rule's generated entries take their place.
     */
    public function replaceManual(RecurringRule $rule, Collection $entries, ?User $by = null): void
    {
        $workspace = Workspace::query()->findOrFail($rule->workspace_id);
        foreach ($entries->whereNotNull('recurring_rule_id')->groupBy('recurring_rule_id') as $ruleId => $ruleEntries) {
            $other = RecurringRule::query()->withoutGlobalScopes()->find($ruleId);
            if (! $other || $other->id === $rule->id) {
                continue;
            }
            $first = $ruleEntries->min(fn ($e) => $e->month)->startOfMonth();
            $other->forceFill(['end_date' => $first->subDay()->max($other->anchor_date->subDay())->toDateString()])->save();
            $this->deleteFuture($other, $first);
        }
        foreach ($entries->whereNull('recurring_rule_id') as $entry) {
            $this->planning->logRevision($workspace, $entry, (string) $entry->amount, null, $by, 'recurring');
            $entry->delete();
        }
    }

    /**
     * "Change the amount from a date" (a raise, a rent increase): the item
     * keeps its old amount until the month before $from and a new item takes
     * the new amount from $from on. Future generated entries are rebuilt;
     * past months and recorded transactions are kept (history).
     */
    public function changeFrom(RecurringRule $rule, CarbonImmutable $from, string $amount): RecurringRule
    {
        $from = $from->startOfMonth();
        if ($rule->anchor_date->gte($from)) {
            $rule->update(['amount' => $amount]);
            $this->regenerateFuture($rule, $from);

            return $rule;
        }

        $first = $this->occurrences($rule, $from, $from->addMonths(13))[0] ?? $from->setDay(min($rule->anchor_date->day, $from->daysInMonth));
        $next = $rule->replicate(['public_id', 'generated_through']);
        $next->amount = $amount;
        $next->anchor_date = $first->toDateString();
        if ($rule->frequency === 'twice_monthly') {
            // The same two days, whichever comes first in the month of the change.
            [$one, $two] = self::twiceDays($rule->anchor_date->day, $rule->second_day);
            $next->anchor_date = $from->setDay(min($one, $from->daysInMonth))->toDateString();
            $next->second_day = $two;
        }

        $rule->update(['end_date' => $from->subDay()->toDateString()]);
        $this->deleteFuture($rule, $from);
        $next->save();
        $this->generate($next);

        return $next;
    }

    /**
     * "My pay falls on another day": the item restarts on $next (the next real
     * date, which also says which weeks for a pay every two weeks). Planned
     * dates from today on are replaced; what was received stays.
     */
    public function changeSchedule(RecurringRule $rule, CarbonImmutable $next, string $frequency, string $amount, ?int $secondDay = null): RecurringRule
    {
        $today = CarbonImmutable::today();

        return DB::transaction(function () use ($rule, $next, $frequency, $amount, $today, $secondDay) {
            $workspace = Workspace::query()->findOrFail($rule->workspace_id);
            PlanEntry::query()->withoutGlobalScopes()->where('recurring_rule_id', $rule->id)
                ->where('status', PlanEntry::EXPECTED)->whereNull('auto_recorded_at')
                ->whereDate('expected_date', '>=', $today->toDateString())
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('transactions')
                    ->whereColumn('transactions.plan_entry_id', 'plan_entries.id')->whereNull('transactions.deleted_at'))
                ->get()->each(function (PlanEntry $entry) use ($workspace) {
                    $this->planning->logRevision($workspace, $entry, (string) $entry->amount, null, null, 'recurring');
                    $entry->delete();
                });

            $new = $rule->replicate(['public_id', 'generated_through']);
            $new->fill(['anchor_date' => $next->toDateString(), 'frequency' => $frequency, 'amount' => $amount, 'end_date' => null, 'second_day' => $frequency === 'twice_monthly' ? $secondDay : null]);
            // The old item ends; with nothing left of it, it goes away.
            if (PlanEntry::query()->withoutGlobalScopes()->where('recurring_rule_id', $rule->id)->exists()) {
                $rule->update(['end_date' => $today->subDay()->max($rule->anchor_date)->toDateString()]);
            } else {
                $rule->delete();
            }
            $new->save();
            $this->generate($new);

            return $new;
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
