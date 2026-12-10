<?php

namespace App\Modules\Planning\Services;

use App\Modules\Engine\Support\M;
use App\Modules\Goals\Models\Goal;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\MonthRecapMailer;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\PlanRevision;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The single write path for plan amounts. Every change is logged in
 * plan_revisions (append-only). Actual transactions are never touched.
 */
class PlanningService
{
    public const SCOPE_MONTH = 'month';

    public const SCOPE_FORWARD = 'forward';   // this month and the following months of the year

    public const SCOPE_YEAR = 'year';         // every month of the year

    /**
     * Sets the planned TOTAL of a line (category / income source / goal) for
     * the months covered by $scope. Recurring entries are kept; the manual
     * entry absorbs the difference.
     *
     * @return list<PlanEntry> the manual entries written
     */
    public function setLineTotal(
        Workspace $workspace,
        Category|IncomeSource|Goal $target,
        CarbonImmutable $month,
        string $amount,
        string $scope = self::SCOPE_MONTH,
        ?User $by = null,
        string $source = 'manual',
        ?int $scenarioId = null,
    ): array {
        $this->assertWithinTimeline($workspace, $month);
        $months = $this->monthsForScope($month, $scope);
        $kind = $this->kindOf($target);

        return DB::transaction(function () use ($workspace, $target, $months, $amount, $kind, $by, $source, $scenarioId) {
            $written = [];
            foreach ($months as $m) {
                $recurring = $this->recurringTotal($workspace, $kind, $target, $m);
                $manual = M::of($amount, $workspace->currency)->minus($recurring);

                if ($manual->isNegative()) {
                    throw ValidationException::withMessages([
                        'amount' => __('planning.errors.below_recurring', [
                            'amount' => Format::money(M::str($recurring), $workspace->currency),
                        ]),
                    ]);
                }

                $written[] = $this->writeManual($workspace, $kind, $target, $m, M::str($manual), $by, $source, $scenarioId);
            }

            return $written;
        });
    }

    /**
     * Writes (creates or updates) the manual entry of a line for one month.
     */
    public function writeManual(
        Workspace $workspace,
        string $kind,
        Model $target,
        CarbonImmutable $month,
        string $amount,
        ?User $by = null,
        string $source = 'manual',
        ?int $scenarioId = null,
        ?int $memberId = null,
    ): PlanEntry {
        $month = $month->startOfMonth();
        $key = PlanEntry::lineKey($kind, $target->getKey(), $memberId, null, 0);

        $entry = PlanEntry::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->whereDate('month', $month->toDateString())
            ->where('line_key', $key)
            ->first();

        $old = $entry?->amount;

        if (! $entry) {
            $entry = new PlanEntry([
                'month' => $month->toDateString(),
                'kind' => $kind,
                'category_id' => $kind === PlanEntry::EXPENSE ? $target->getKey() : null,
                'income_source_id' => $kind === PlanEntry::INCOME ? $target->getKey() : null,
                'goal_id' => $kind === PlanEntry::SAVINGS ? $target->getKey() : null,
                'member_id' => $memberId,
                'occurrence' => 0,
                'status' => PlanEntry::EXPECTED,
                'line_key' => $key,
            ]);
            $entry->workspace_id = $workspace->id;
            if ($kind === PlanEntry::INCOME && $target instanceof IncomeSource) {
                $entry->member_id = $target->member_id;
            }
        }

        if ($old !== null && M::of($old, $workspace->currency)->isEqualTo(M::of($amount, $workspace->currency))) {
            return $entry; // nothing changed, no revision
        }

        $entry->amount = $amount;
        $entry->save();

        $this->logRevision($workspace, $entry, $old, $amount, $by, $source, $scenarioId);

        return $entry;
    }

    public function logRevision(Workspace $workspace, PlanEntry $entry, ?string $old, ?string $new, ?User $by, string $source, ?int $scenarioId = null): void
    {
        $revision = new PlanRevision([
            'plan_entry_id' => $entry->id,
            'month' => $entry->month->toDateString(),
            'line_key' => $entry->line_key,
            'old_amount' => $old,
            'new_amount' => $new,
            'changed_by' => $by?->id ?? auth()->id(),
            'source' => $source,
            'scenario_id' => $scenarioId,
        ]);
        $revision->workspace_id = $workspace->id;
        $revision->save();
    }

    /**
     * Copies the manual plan of $from into $to (overwrites $to's manual lines).
     */
    public function copyMonth(Workspace $workspace, CarbonImmutable $from, CarbonImmutable $to, ?User $by = null): int
    {
        $this->assertWithinTimeline($workspace, $to);

        return DB::transaction(function () use ($workspace, $from, $to, $by) {
            $entries = PlanEntry::query()->withoutGlobalScopes()
                ->where('workspace_id', $workspace->id)
                ->whereDate('month', $from->startOfMonth()->toDateString())
                ->where('line_key', 'like', '%:m:0') // manual lines only; recurring items generate themselves
                ->get();

            $count = 0;
            foreach ($entries as $e) {
                $target = match ($e->kind) {
                    PlanEntry::INCOME => IncomeSource::withoutGlobalScopes()->find($e->income_source_id),
                    PlanEntry::SAVINGS => Goal::withoutGlobalScopes()->find($e->goal_id),
                    default => Category::withoutGlobalScopes()->find($e->category_id),
                };
                if (! $target) {
                    continue;
                }
                $this->writeManual($workspace, $e->kind, $target, $to, (string) $e->amount, $by, 'copy', memberId: $e->kind === PlanEntry::INCOME ? null : $e->member_id);
                $count++;
            }

            return $count;
        });
    }

    public function copyYear(Workspace $workspace, int $fromYear, int $toYear, ?User $by = null): int
    {
        $count = 0;
        for ($m = 1; $m <= 12; $m++) {
            $to = CarbonImmutable::create($toYear, $m, 1);
            if ($to->lt($workspace->startMonth())) {
                continue;
            }
            $count += $this->copyMonth($workspace, CarbonImmutable::create($fromYear, $m, 1), $to, $by);
        }

        return $count;
    }

    /**
     * Value of a line at the start of $month, derived from the revision log
     * ("original plan"). Null when the line did not exist then.
     */
    public function originalAmount(Workspace $workspace, string $lineKey, CarbonImmutable $month): ?string
    {
        $before = PlanRevision::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->whereDate('month', $month->toDateString())
            ->where('line_key', $lineKey)
            ->where('created_at', '<', $month->startOfMonth())
            ->orderByDesc('id')
            ->first();

        if ($before) {
            return $before->new_amount;
        }

        $first = PlanRevision::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->whereDate('month', $month->toDateString())
            ->where('line_key', $lineKey)
            ->orderBy('id')
            ->first();

        return $first?->new_amount;
    }

    /**
     * originalAmount() of every line of a month, in one query.
     *
     * @return array<string, ?string> line key => amount
     */
    public function originalAmounts(Workspace $workspace, CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $out = [];
        $before = [];
        foreach (PlanRevision::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
            ->whereDate('month', $start->toDateString())->orderBy('id')->get(['line_key', 'new_amount', 'created_at']) as $r) {
            if ($r->created_at->lt($start)) {
                $before[$r->line_key] = $r->new_amount;   // the last one before the month started
            }
            $out[$r->line_key] ??= $r->new_amount;        // else the first one ever
        }

        return $before + $out;
    }

    public function closeMonth(Workspace $workspace, CarbonImmutable $month, User $by): void
    {
        // workspace_id is not fillable: set it by hand so this also works
        // outside a request (the month-end settlement calls it directly).
        $closure = MonthClosure::query()->withoutGlobalScopes()->firstOrNew(
            ['workspace_id' => $workspace->id, 'month' => $month->startOfMonth()->toDateString()],
            ['closed_at' => now(), 'closed_by' => $by->id],
        );
        if (! $closure->exists) {
            $closure->workspace_id = $workspace->id;
            $closure->save();
            // Month-end recap to the members (queued, sent once the closing is saved).
            app(MonthRecapMailer::class)->monthClosed($workspace, $month->startOfMonth(), $by);
        }
    }

    public function reopenMonth(Workspace $workspace, CarbonImmutable $month): void
    {
        MonthClosure::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->whereDate('month', $month->startOfMonth()->toDateString())
            ->delete();
    }

    public function isClosed(Workspace $workspace, CarbonImmutable $month): bool
    {
        return MonthClosure::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->whereDate('month', $month->startOfMonth()->toDateString())
            ->exists();
    }

    /**
     * @return list<CarbonImmutable>
     */
    public function monthsForScope(CarbonImmutable $month, string $scope): array
    {
        $month = $month->startOfMonth();
        $months = match ($scope) {
            self::SCOPE_FORWARD => range($month->month, 12),
            self::SCOPE_YEAR => range(1, 12),
            default => [$month->month],
        };

        return array_map(fn ($m) => CarbonImmutable::create($month->year, $m, 1), $months);
    }

    public function assertWithinTimeline(Workspace $workspace, CarbonImmutable $month): void
    {
        if ($month->startOfMonth()->lt($workspace->startMonth())) {
            throw ValidationException::withMessages([
                'month' => __('planning.errors.before_start', ['month' => Format::month($workspace->startMonth())]),
            ]);
        }
    }

    private function kindOf(Model $target): string
    {
        return match (true) {
            $target instanceof IncomeSource => PlanEntry::INCOME,
            $target instanceof Goal => PlanEntry::SAVINGS,
            default => PlanEntry::EXPENSE,
        };
    }

    private function recurringTotal(Workspace $workspace, string $kind, Model $target, CarbonImmutable $month): Money
    {
        $column = match ($kind) {
            PlanEntry::INCOME => 'income_source_id',
            PlanEntry::SAVINGS => 'goal_id',
            default => 'category_id',
        };

        $sum = Dec::sum(PlanEntry::query()->withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->whereDate('month', $month->toDateString())
            ->where('kind', $kind)
            // A main line's total includes its sub-lines (they roll up to it).
            ->whereIn($column, $target instanceof Category
                ? Category::withoutGlobalScopes()->where('parent_id', $target->getKey())->pluck('id')->push($target->getKey())->all()
                : [$target->getKey()])
            // Every entry of the line except the manual one (recurring, or
            // left behind by a cancelled recurring rule).
            ->where('line_key', '!=', PlanEntry::lineKey($kind, $target->getKey(), null, null, 0)));

        return M::of($sum, $workspace->currency);
    }
}
