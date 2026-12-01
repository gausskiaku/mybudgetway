<?php

namespace App\Modules\Engine;

use App\Modules\Engine\Input\EngineInput;
use App\Modules\Engine\Input\IncomeLine;
use App\Modules\Engine\Result\CategoryResult;
use App\Modules\Engine\Result\EngineResult;
use App\Modules\Engine\Result\MonthResult;
use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use Brick\Money\Money;

/**
 * The one and only place where money figures are computed.
 * Dashboard, planning, reports, exports and what-if all call this.
 *
 *  Planned   PC_m = PC_{m-1} + PI_m − PE_m − PS_m − PROV_m + REL_m + ADJ_m + PDEBT_m   PC_{start−1} = opening
 *
 *  Debts: DEBT = money borrowed, lent or repaid (actual). PDEBT = DEBT with the
 *  confirmed scheduled repayments replaced by the schedule itself, so a planned
 *  "100 a month to Mum" lowers the planned balance every month, and confirming
 *  it does not count it twice.
 *
 *  PAID: in a shared space, spending paid personally by a member ("paid by
 *  Noah") is spending of the household but did not leave the joint account:
 *  it is added back to the actual and projected balances (never planned).
 *
 *  Provisions (yearly bills): PROV_m = (target − reserve at start of m) ÷ months
 *  left until the due month (min 1), half-up; the planned reserve carries
 *  forward and pays the bill in the due month (REL = min(reserve, planned
 *  bill)), so the bill does not hit the planned balance at once. The actual chain is real money: no provisions.
 *  Actual    AC_m = AC_{m-1} + AI_m − AE_m − AS_m + ADJ_m        AC_{start−1} = opening
 *  Projected FC_m = AC_m                                          (m < current, or current closed)
 *            FC_cur = AC_{cur−1} + (AI + still expected) − Σc max(PE_c, AE_c) − Σg (max(PS_g, contributed_g) − withdrawn_g) + ADJ
 *            FC_m = FC_{m-1} + PI_m − PE_m − PS_m + ADJ_m        (m > current)
 *  The projection is real money too: no provisions (the reserve is in the account until the bill is paid).
 *
 * The chain runs over every month of the range, including empty ones,
 * so a balance is never reset and never skipped.
 */
final class FinancialEngine
{
    public function run(EngineInput $input): EngineResult
    {
        $cur = $input->currency;
        $opening = M::of($input->openingBalance, $cur);

        $pc = $opening;
        $ac = $opening;
        $fc = $opening;
        $months = [];
        $schedule = Provisions::schedule($input);
        $circleCarried = M::zero($cur);

        foreach (Months::between($input->startMonth, $input->endMonth) as $ym) {
            $month = $input->month($ym);
            $period = $ym < $input->currentMonth ? 'past' : ($ym === $input->currentMonth ? 'current' : 'future');

            // Income
            $pi = M::zero($cur);
            $aiLines = M::zero($cur);
            $stillExpected = M::zero($cur);
            $incomeOut = [];
            foreach ($month->incomeLines as $line) {
                $pi = $pi->plus(M::of($line->planned, $cur));
                $aiLines = $aiLines->plus(M::of($line->actual, $cur));
                if ($line->status === IncomeLine::EXPECTED) {
                    $stillExpected = $stillExpected->plus(M::of($line->planned, $cur));
                }
                $incomeOut[$line->key] = [
                    'key' => $line->key,
                    'label' => $line->label,
                    'planned' => M::str(M::of($line->planned, $cur)),
                    'actual' => M::str(M::of($line->actual, $cur)),
                    'status' => $line->status,
                    'expected_date' => $line->expectedDate,
                ];
            }
            $ai = $aiLines->plus(M::of($month->otherIncome, $cur));

            // Expenses per category
            $pe = M::zero($cur);
            $ae = M::zero($cur);
            $projectedExpenses = M::zero($cur);
            $categories = [];
            foreach ($month->expenseLines as $key => $line) {
                $p = M::of($line->planned, $cur);
                $a = M::of($line->actual, $cur);
                $pe = $pe->plus($p);
                $ae = $ae->plus($a);
                $max = M::max($p, $a);
                $projectedExpenses = $projectedExpenses->plus($max);

                $categories[(string) $key] = new CategoryResult(
                    key: (string) $key,
                    label: $line->label,
                    planned: M::str($p),
                    actual: M::str($a),
                    remaining: M::str($p->minus($a)),
                    usedPct: M::percent($a, $p),
                    status: CategoryStatus::evaluate($p, $a, $line->warnPct ?? $input->warnPct, $line->exceedPct ?? $input->exceedPct),
                    projected: M::str($max),
                );
            }

            // Savings (a separate flow, never counted as spending)
            $ps = M::zero($cur);
            $as = M::zero($cur);
            // Projection: what is planned and not done yet is still expected, goal by goal;
            // money taken back from a goal is in the account again.
            $projectedSavings = M::zero($cur);
            $savingsOut = [];
            foreach ($month->savingsLines as $key => $line) {
                $ps = $ps->plus(M::of($line->planned, $cur));
                $as = $as->plus(M::of($line->actual, $cur));
                $withdrawn = M::of($line->withdrawn, $cur);
                $projectedSavings = $projectedSavings->plus(M::max(M::of($line->planned, $cur), M::of($line->actual, $cur)->plus($withdrawn)))->minus($withdrawn);
                $savingsOut[(string) $key] = [
                    'key' => (string) $key,
                    'label' => $line->label,
                    'planned' => M::str(M::of($line->planned, $cur)),
                    'actual' => M::str(M::of($line->actual, $cur)),
                ];
            }

            $adj = M::of($month->adjustments, $cur);
            // Debts between people: real cash movements, never income or spending.
            $debt = M::of($month->debtFlows, $cur);
            // Repayments still due this month: only the projection expects them (never planned or actual).
            $due = M::of($month->debtDue, $cur);
            $plannedDebt = $debt->minus(M::of($month->debtScheduledActual, $cur))->plus(M::of($month->debtPlanned, $cur));

            // Provisions for yearly bills (planned set-aside, released in the due month).
            $prov = $schedule[$ym]['prov'];
            $rel = $schedule[$ym]['rel'];
            $provisionOut = $schedule[$ym]['lines'];

            // Savings circles (tontine): money paid in or received, never spending or income.
            $circlePlanned = M::of($month->circlePlanned, $cur);
            $circleActual = M::of($month->circleActual, $cur);
            $circleDue = M::of($month->circleDue, $cur);

            $plannedResult = $pi->minus($pe)->minus($ps)->minus($prov)->plus($rel)->plus($adj)->plus($plannedDebt)->plus($circlePlanned);
            $paidByMembers = M::of($month->memberPaid, $cur);
            $actualResult = $ai->minus($ae)->minus($as)->plus($adj)->plus($debt)->plus($paidByMembers)->plus($circleActual);

            $pcOpening = $pc;
            $acOpening = $ac;
            $fcOpening = $fc;

            $pc = $pc->plus($plannedResult);
            $ac = $ac->plus($actualResult);

            if ($period === 'past' || ($period === 'current' && $month->closed)) {
                $fc = $ac;
                if ($period === 'current') {
                    // Closed early: turns not confirmed yet are still to pay, next month.
                    $circleCarried = $circleDue->plus($due);
                }
            } elseif ($period === 'current') {
                // AC_{cur−1} is the actual opening of the current month.
                $fc = $acOpening
                    ->plus($ai)->plus($stillExpected)
                    ->minus($projectedExpenses)
                    ->minus($projectedSavings)
                    ->plus($adj)->plus($debt)->plus($due)->plus($paidByMembers)
                    ->plus($circleActual)->plus($circleDue);
            } else {
                // Real money: the reserve of a yearly bill is still in the account until it is paid.
                $fc = $fc->plus($plannedResult)->plus($prov)->minus($rel)->plus($due)->plus($circleDue)->plus($circleCarried);
                $circleCarried = M::zero($cur);
            }

            $months[$ym] = new MonthResult(
                month: $ym,
                period: $period,
                closed: $month->closed,
                plannedIncome: M::str($pi),
                plannedExpenses: M::str($pe),
                plannedSavings: M::str($ps),
                actualIncome: M::str($ai),
                actualExpenses: M::str($ae),
                actualSavings: M::str($as),
                adjustments: M::str($adj),
                stillExpectedIncome: M::str($stillExpected),
                plannedResult: M::str($plannedResult),
                actualResult: M::str($actualResult),
                projectedResult: M::str($fc->minus($fcOpening)),
                plannedOpening: M::str($pcOpening),
                plannedClosing: M::str($pc),
                actualOpening: M::str($acOpening),
                actualClosing: M::str($ac),
                projectedOpening: M::str($fcOpening),
                projectedClosing: M::str($fc),
                categories: $categories,
                incomeLines: $incomeOut,
                savingsLines: $savingsOut,
                plannedProvisions: M::str($prov),
                provisionRelease: M::str($rel),
                provisionLines: $provisionOut,
                debtFlows: M::str($debt),
                debtDue: M::str($due),
                plannedDebtFlows: M::str($plannedDebt),
                scheduledDebt: M::str(M::of($month->debtPlanned, $cur)),
                memberPaid: M::str($paidByMembers),
                circlePlanned: M::str($circlePlanned),
                circleActual: M::str($circleActual),
                circleReserve: M::str(M::of($month->circleReserve, $cur)),
            );
        }

        return new EngineResult($cur, M::str($opening), $input->currentMonth, $months, $input->warnPct, $input->exceedPct);
    }

    /**
     * Convenience for callers holding Money objects.
     */
    public static function money(string $amount, string $currency): Money
    {
        return M::of($amount, $currency);
    }
}
