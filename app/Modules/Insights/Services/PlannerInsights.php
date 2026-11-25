<?php

namespace App\Modules\Insights\Services;

use App\Modules\Engine\Result\EngineResult;
use App\Modules\Engine\Support\M;
use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Planning\Models\Category;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Financial-planner indicators, all from the single engine result and exact
 * decimals (brick/money): savings rate, money left to assign, emergency fund
 * coverage, needs / wants / savings, sinking funds, goals behind schedule.
 */
class PlannerInsights
{
    public const COVER_MONTHS = [3, 6];

    /**
     * Savings ÷ income, planned and actual, in % (null without income).
     *
     * @return array{planned: ?string, actual: ?string}
     */
    public static function savingsRate(string $plannedSavings, string $plannedIncome, string $actualSavings, string $actualIncome, string $currency): array
    {
        return [
            'planned' => M::percent(M::of($plannedSavings, $currency), M::of($plannedIncome, $currency)),
            'actual' => M::percent(M::of($actualSavings, $currency), M::of($actualIncome, $currency)),
        ];
    }

    /**
     * "Left to assign" (zero-based budget): planned income − expenses − savings.
     */
    public static function leftToAssign(string $plannedIncome, string $plannedExpenses, string $plannedSavings, string $currency): string
    {
        return M::str(M::of($plannedIncome, $currency)->minus(M::of($plannedExpenses, $currency))->minus(M::of($plannedSavings, $currency)));
    }

    /**
     * Planned monthly spending of the categories marked essential.
     */
    public function essentialMonthly(EngineResult $result, string $month): string
    {
        $essential = Category::query()->where('is_essential', true)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $total = BigDecimal::zero();
        if ($result->has($month)) {
            foreach ($result->month($month)->categories as $key => $c) {
                if (in_array((string) $key, $essential, true)) {
                    $total = $total->plus($c->planned);
                }
            }
        }

        return (string) $total->toScale(2);
    }

    /**
     * Suggested emergency fund target: essential monthly spending × N months.
     */
    public static function emergencyTarget(string $essentialMonthly, int $months): string
    {
        return (string) BigDecimal::of($essentialMonthly)->multipliedBy($months)->toScale(2);
    }

    /**
     * How many months of essential spending the emergency fund covers.
     *
     * @return array{goal: Goal, saved: string, months: ?string, target_months: int}|null
     */
    public function emergencyCoverage(Workspace $workspace, EngineResult $result, string $month): ?array
    {
        $goal = Goal::query()->where('type', 'emergency')->where('status', '!=', 'completed')->first();
        if (! $goal) {
            return null;
        }
        $saved = app(GoalService::class)->saved($goal);
        $monthly = $this->essentialMonthly($result, $month);

        return [
            'goal' => $goal,
            'saved' => $saved,
            'months' => BigDecimal::of($monthly)->isZero() ? null : preg_replace('/\.0$/', '', (string) BigDecimal::of($saved)->dividedBy($monthly, 1, RoundingMode::DOWN)),
            'target_months' => (int) ($goal->cover_months ?: 3),
        ];
    }

    /**
     * Needs (essential), wants (other spending) and savings in % of income,
     * planned and actual, next to the 50/30/20 guide.
     *
     * @return array<string, array{planned: ?string, actual: ?string, guide: int}>
     */
    public function needsWantsSavings(EngineResult $result, string $from, string $to, string $currency): array
    {
        $essential = Category::query()->where('is_essential', true)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $sum = ['needs' => [BigDecimal::zero(), BigDecimal::zero()], 'wants' => [BigDecimal::zero(), BigDecimal::zero()]];
        foreach ($result->categoryTotals($from, $to) as $key => $c) {
            $bucket = in_array((string) $key, $essential, true) ? 'needs' : 'wants';
            $sum[$bucket][0] = $sum[$bucket][0]->plus($c->planned);
            $sum[$bucket][1] = $sum[$bucket][1]->plus($c->actual);
        }
        $t = $result->totals($from, $to);
        $pct = fn (BigDecimal $part, string $income) => M::percent(M::of((string) $part->toScale(2), $currency), M::of($income, $currency));

        return [
            'needs' => ['planned' => $pct($sum['needs'][0], $t['plannedIncome']), 'actual' => $pct($sum['needs'][1], $t['actualIncome']), 'guide' => 50],
            'wants' => ['planned' => $pct($sum['wants'][0], $t['plannedIncome']), 'actual' => $pct($sum['wants'][1], $t['actualIncome']), 'guide' => 30],
            'savings' => ['planned' => $pct(BigDecimal::of($t['plannedSavings']), $t['plannedIncome']), 'actual' => $pct(BigDecimal::of($t['actualSavings']), $t['actualIncome']), 'guide' => 20],
        ];
    }

    /**
     * Sinking funds: a category with a yearly amount sets aside a share every
     * month (target ÷ 12, or what is left ÷ months until the due month) and
     * keeps a reserve: provisions since the last due month − spending.
     *
     * @return list<array{category: Category, annual: string, monthly: string, reserve: string, due: ?string, alert: bool}>
     */
    public function sinkingFunds(Workspace $workspace, CarbonImmutable $month): array
    {
        $out = [];
        foreach (Category::query()->active()->topLevel()->whereNotNull('annual_target')->where('annual_target', '>', 0)->get() as $c) {
            $annual = BigDecimal::of((string) $c->annual_target);
            // The 12-month cycle ends with the due month (or December).
            $dueMonth = (int) ($c->due_month ?: 12);
            $due = $month->setMonth($dueMonth)->startOfMonth();
            if ($due->lt($month->startOfMonth())) {
                $due = $due->addYear();
            }
            $cycleStart = $due->subMonths(11)->max($workspace->startMonth());
            $elapsed = (int) $cycleStart->diffInMonths($month->startOfMonth()) + 1;
            $spent = Dec::sum(DB::table('transactions')->where('workspace_id', $workspace->id)->whereNull('deleted_at')->where('type', 'expense')
                ->whereIn('category_id', Category::query()->where('parent_id', $c->id)->pluck('id')->push($c->id))
                ->whereBetween('occurred_on', [$cycleStart->toDateString(), $month->endOfMonth()->toDateString()]));
            $monthsLeft = max(1, (int) $month->startOfMonth()->diffInMonths($due) + 1);
            $remaining = $annual->minus($spent);
            $monthly = $c->due_month
                ? ($remaining->isPositive() ? $remaining->dividedBy($monthsLeft, 2, RoundingMode::HALF_UP) : BigDecimal::zero())
                : $annual->dividedBy(12, 2, RoundingMode::HALF_UP);
            $provisioned = $annual->dividedBy(12, 2, RoundingMode::HALF_UP)->multipliedBy(min($elapsed, 12));
            $reserve = $provisioned->minus($spent)->toScale(2);
            $daysToDue = (int) CarbonImmutable::now()->startOfDay()->diffInDays($due, false);

            $out[] = [
                'category' => $c,
                'annual' => (string) $annual->toScale(2),
                'monthly' => (string) $monthly->toScale(2),
                'reserve' => (string) $reserve,
                'due' => $c->due_month ? $due->format('Y-m') : null,
                // Warn 30 to 60 days before a big bill when the reserve is short.
                'alert' => $c->due_month !== null && $daysToDue >= 0 && $daysToDue <= 60 && $reserve->isLessThan($annual),
            ];
        }

        return $out;
    }

    /**
     * Goals whose required monthly amount (to reach the target date) is above
     * what is planned each month.
     *
     * @return list<array{goal: Goal, required: string, planned: string, missing: string}>
     */
    public function goalsBehind(Workspace $workspace): array
    {
        $out = [];
        foreach (app(GoalService::class)->summaries($workspace) as $s) {
            $goal = $s['goal'] ?? null;
            $required = $s['math']['required_monthly'] ?? null;
            if (! $goal || ! $goal->target_date || $required === null) {
                continue;
            }
            $planned = (string) ($goal->monthly_amount ?? '0.00');
            if (BigDecimal::of($required)->isGreaterThan($planned)) {
                $out[] = ['goal' => $goal, 'required' => $required, 'planned' => $planned, 'missing' => (string) BigDecimal::of($required)->minus($planned)->toScale(2)];
            }
        }

        return $out;
    }
}
