<?php

namespace App\Modules\Insights\Services;

use App\Modules\Debts\Services\DebtScheduleService;
use App\Modules\Debts\Services\DebtService;
use App\Modules\Engine\Result\EngineResult;
use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Planning\Models\Category;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Installed;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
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
     * "Left to assign" (zero-based budget): planned income − expenses − savings
     * − provisions set aside for yearly bills + the reserve that pays a bill this month
     * + planned debt repayments (signed: what I repay is negative).
     */
    public static function leftToAssign(string $plannedIncome, string $plannedExpenses, string $plannedSavings, string $currency, string $provisions = '0', string $release = '0', string $scheduledDebt = '0', string $circles = '0'): string
    {
        return M::str(M::of($plannedIncome, $currency)->minus(M::of($plannedExpenses, $currency))->minus(M::of($plannedSavings, $currency))
            ->minus(M::of($provisions, $currency))->plus(M::of($release, $currency))->plus(M::of($scheduledDebt, $currency))->plus(M::of($circles, $currency)));
    }

    /**
     * What I must pay every month on the debts I owe: the minimum payment, or
     * the planned repayment (per month) when there is no minimum. These are
     * needs: a loan keeps running when income stops.
     */
    public function debtObligations(?int $workspaceId = null): string
    {
        $workspaceId ??= app(CurrentWorkspace::class)->id();
        if ($workspaceId === null || ! DebtService::installed() || ! Installed::debtPlans()) {
            return '0.00';
        }
        $today = CarbonImmutable::today()->toDateString();
        $schedules = DB::table('debt_schedules')->where('workspace_id', $workspaceId)->whereNull('paused_at')
            ->where('starts_on', '<=', CarbonImmutable::today()->addYear()->toDateString())
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today))
            ->orderBy('starts_on')->get(['debt_id', 'amount', 'frequency'])->keyBy('debt_id');
        $currency = (string) DB::table('workspaces')->where('id', $workspaceId)->value('currency');
        $total = BigDecimal::zero();
        foreach (DB::table('debts')->where('workspace_id', $workspaceId)->where('direction', 'i_owe')->where('status', 'open')->get(['id', 'minimum_payment']) as $d) {
            if ($d->minimum_payment !== null) {
                $total = $total->plus((string) $d->minimum_payment);
            } elseif (isset($schedules[$d->id])) {
                $total = $total->plus(DebtScheduleService::monthlyEquivalent((string) $schedules[$d->id]->amount, $schedules[$d->id]->frequency, $currency));
            }
        }

        return (string) $total->toScale(2);
    }

    /**
     * Average planned monthly spending of the categories marked essential, plus the
     * minimum debt repayments.
     */
    public function essentialMonthly(EngineResult $result, string $month): string
    {
        $essential = Category::query()->where('is_essential', true)->pluck('id')->map(fn ($id) => (string) $id)->all();
        $total = BigDecimal::zero();
        $months = 0;
        // The average of the coming year: a yearly insurance counts for a twelfth,
        // whatever the month. Months not planned yet do not lower it.
        foreach ($result->range($month, Months::add($month, 11)) as $row) {
            $sum = BigDecimal::zero();
            foreach ($row->categories as $key => $c) {
                if (in_array((string) $key, $essential, true)) {
                    $sum = $sum->plus($c->planned);
                }
            }
            if ($sum->isPositive()) {
                $total = $total->plus($sum);
                $months++;
            }
        }
        if ($months > 0) {
            $total = $total->dividedBy($months, 2, RoundingMode::HALF_UP);
        }

        return (string) $total->plus($this->debtObligations())->toScale(2);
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
        $goal = Goal::query()->where('type', 'emergency')->whereNotIn('status', Goal::DONE)->first();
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
        // Debt repayments: the minimums are needs, anything above goes with savings (the "20").
        $months = count($result->range($from, $to));
        $minimums = BigDecimal::of($this->debtObligations())->multipliedBy($months);
        $repaid = [BigDecimal::of($t['scheduledDebt'] ?? '0')->negated(), BigDecimal::of($this->debtRepaid($from, $to))];
        $debtSavings = [];
        foreach ([0, 1] as $i) {
            $need = $repaid[$i]->isLessThan($minimums) ? $repaid[$i] : $minimums;
            $sum['needs'][$i] = $sum['needs'][$i]->plus($need);
            $debtSavings[$i] = $repaid[$i]->minus($need);
        }
        $pct = fn (BigDecimal $part, string $income) => M::percent(M::of((string) $part->toScale(2), $currency), M::of($income, $currency));

        return [
            'needs' => ['planned' => $pct($sum['needs'][0], $t['plannedIncome']), 'actual' => $pct($sum['needs'][1], $t['actualIncome']), 'guide' => 50],
            'wants' => ['planned' => $pct($sum['wants'][0], $t['plannedIncome']), 'actual' => $pct($sum['wants'][1], $t['actualIncome']), 'guide' => 30],
            'savings' => ['planned' => $pct(BigDecimal::of($t['plannedSavings'])->plus($debtSavings[0]), $t['plannedIncome']), 'actual' => $pct(BigDecimal::of($t['actualSavings'])->plus($debtSavings[1]), $t['actualIncome']), 'guide' => 20],
        ];
    }

    /**
     * What was really repaid on the debts I owe over the months (Y-m).
     */
    private function debtRepaid(string $from, string $to): string
    {
        $id = app(CurrentWorkspace::class)->id();
        if ($id === null || ! DebtService::installed()) {
            return '0.00';
        }

        return Dec::sum(DB::table('debt_payments as p')->join('debts as d', 'd.id', '=', 'p.debt_id')
            ->where('p.workspace_id', $id)->where('d.direction', 'i_owe')
            ->whereBetween('p.paid_on', [$from.'-01', Months::lastDay($to)]), 'p.amount');
    }

    /**
     * Annual bills (sinking funds), straight from the engine (one model, see
     * docs/financial-engine.md): the provision set aside this month, the
     * planned reserve (what the plan has put aside so far) and the actual
     * reserve (put aside so far − what was really spent on the bill in this
     * cycle). A warning shows 60 days before the bill when the planned
     * reserve will not cover it.
     *
     * @return list<array{category: Category, annual: string, monthly: string, reserve: string, actual_reserve: ?string, due: string, months_left: int, alert: bool}>
     */
    public function sinkingFunds(Workspace $workspace, CarbonImmutable $month, ?EngineResult $result = null): array
    {
        $ym = $month->format('Y-m');
        $result ??= app(LedgerReader::class)->result($workspace, max($ym, now()->addMonths(12)->format('Y-m')));
        if (! $result->has($ym)) {
            return [];
        }
        $lines = $result->month($ym)->provisionLines;
        $out = [];
        foreach (Category::query()->whereIn('id', array_keys($lines))->orderBy('due_month')->orderBy('name')->get() as $c) {
            $line = $lines[(string) $c->id];
            $due = CarbonImmutable::parse($line['due'].'-01');
            $cycleStart = $due->subMonths(11)->max($workspace->startMonth());
            if ($c->provision_from) {
                $cycleStart = $cycleStart->max($c->provision_from);
            }
            $spent = Dec::sum(DB::table('transactions')->where('workspace_id', $workspace->id)->whereNull('deleted_at')->where('type', 'expense')
                ->whereIn('category_id', Category::query()->where('parent_id', $c->id)->pluck('id')->push($c->id))
                ->whereBetween('occurred_on', [$cycleStart->toDateString(), $month->endOfMonth()->toDateString()]));
            // Actual reserve, to date: what the plan has set aside so far (end of this month, before the
            // bill) minus what was really paid for the bill in this cycle. The planned release is NOT added
            // back (that counted the bill twice). A future month has no actual reserve yet.
            $actual = $month->startOfMonth()->gt(CarbonImmutable::now()->startOfMonth())
                ? null
                : BigDecimal::of($line['reserve'])->minus($spent)->toScale(2);
            $daysToDue = (int) CarbonImmutable::now()->startOfDay()->diffInDays($due, false);
            // Close to the bill, warn when the plan has to catch up (more than a twelfth a month) or the real reserve is behind the plan.
            $catchUp = BigDecimal::of($line['set_aside'])->isGreaterThan(BigDecimal::of($line['target'])->dividedBy(12, 2, RoundingMode::HALF_UP));
            $out[] = [
                'category' => $c,
                'annual' => $line['target'],
                'monthly' => $line['set_aside'],
                'reserve' => $line['reserve'],
                'actual_reserve' => $actual === null ? null : (string) $actual,
                'due' => $line['due'],
                'months_left' => $line['months_left'],
                'alert' => $daysToDue >= 0 && $daysToDue <= 60 && ($catchUp || ($actual !== null && $actual->isLessThan($line['reserve']))),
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
