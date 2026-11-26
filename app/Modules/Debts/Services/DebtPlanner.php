<?php

namespace App\Modules\Debts\Services;

use App\Modules\Debts\Models\Debt;
use App\Modules\Engine\DebtMath;
use App\Modules\Engine\Support\M;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The planning side of debts: estimated end date and interest, repayments
 * compared with income, avalanche / snowball strategies. Every figure comes
 * from the engine (DebtMath) and exact decimals.
 */
class DebtPlanner
{
    public function __construct(private DebtService $debts, private DebtScheduleService $schedules) {}

    /**
     * End date and interest still to pay: from the planned repayments when
     * there are some, else from the minimum payment (monthly).
     *
     * @return array{source: ?string, end_date: ?string, never_ends: bool, remaining_interest: string, total_interest: string, monthly: string}
     */
    public function estimate(Workspace $workspace, Debt $debt, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $cur = $workspace->currency;
        $paidInterest = $this->debts->interestPaid($debt);
        $out = ['source' => null, 'end_date' => null, 'never_ends' => false, 'remaining_interest' => '0.00', 'total_interest' => $paidInterest, 'monthly' => '0.00'];
        if ($debt->status !== Debt::OPEN) {
            return $out;
        }
        $forecast = $this->schedules->forecast($workspace, $debt, $today);
        if ($forecast['schedule']) {
            $out = ['source' => 'schedule', 'end_date' => $forecast['end_date'], 'never_ends' => $forecast['never_ends'], 'remaining_interest' => $forecast['remaining_interest'], 'monthly' => $forecast['monthly']] + $out;
        } elseif ($debt->minimum_payment !== null && M::of((string) $debt->minimum_payment, $cur)->isPositive()) {
            $remaining = M::of((string) $debt->amount, $cur)->minus(M::of($this->debts->paid($debt), $cur));
            $a = DebtMath::amortize(M::str($remaining), $debt->interest_rate !== null ? (string) $debt->interest_rate : null, (string) $debt->minimum_payment, 12, $cur);
            $out = [
                'source' => 'minimum',
                'end_date' => $a['paid_off'] && $a['periods'] > 0 ? $today->startOfMonth()->addMonthsNoOverflow($a['periods'])->toDateString() : null,
                'never_ends' => ! $a['paid_off'],
                'remaining_interest' => $a['total_interest'],
                'monthly' => M::str(M::of((string) $debt->minimum_payment, $cur)),
            ] + $out;
        }
        $out['total_interest'] = M::str(M::of($paidInterest, $cur)->plus(M::of($out['remaining_interest'], $cur)));

        return $out;
    }

    /**
     * Monthly repayments of what I owe compared with the planned income of
     * the month ("your debts take 18 % of your income"), with and without
     * the mortgage (usual guides: under 20 % without it, under 36 % in all).
     *
     * @param  Collection<int, array<string, mixed>>  $summaries
     * @return array{monthly: string, monthly_no_mortgage: string, income: string, ratio: ?string, ratio_no_mortgage: ?string, interest_paid: string}
     */
    public function overview(Workspace $workspace, Collection $summaries, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $cur = $workspace->currency;
        $monthly = M::zero($cur);
        $noMortgage = M::zero($cur);
        $interest = M::zero($cur);
        foreach ($summaries as $s) {
            $debt = $s['debt'];
            $interest = $interest->plus(M::of($s['interest_paid'] ?? '0', $cur));
            if (! $debt->iOwe() || ! in_array($s['state'], [Debt::OPEN, 'overdue'], true)) {
                continue;
            }
            $m = M::of($this->monthlyPayment($workspace, $debt), $cur);
            $monthly = $monthly->plus($m);
            if ($debt->kindName() !== 'mortgage') {
                $noMortgage = $noMortgage->plus($m);
            }
        }
        $income = $this->monthlyIncome($workspace, $today);

        return [
            'monthly' => M::str($monthly),
            'monthly_no_mortgage' => M::str($noMortgage),
            'income' => $income,
            'ratio' => DebtMath::incomeRatio(M::str($monthly), $income, $cur),
            'ratio_no_mortgage' => DebtMath::incomeRatio(M::str($noMortgage), $income, $cur),
            'interest_paid' => M::str($interest),
        ];
    }

    /**
     * Avalanche and snowball for the open debts I owe, with a monthly budget
     * (default: what is planned today, schedules or minimums).
     *
     * @return array{debts: list<array{key: string, label: string, kind: string, balance: string, rate: ?string, minimum: ?string}>, budget: string, minimums: string, strategies: array<string, array<string, mixed>>, ends: array<string, ?string>, saving: string}
     */
    public function strategies(Workspace $workspace, ?string $budget = null, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $cur = $workspace->currency;
        $list = [];
        $planned = M::zero($cur);
        foreach ($this->debts->summaries($workspace) as $s) {
            $debt = $s['debt'];
            if (! $debt->iOwe() || ! in_array($s['state'], [Debt::OPEN, 'overdue'], true) || ! M::of($s['remaining'], $cur)->isPositive()) {
                continue;
            }
            $monthly = $this->monthlyPayment($workspace, $debt);
            $planned = $planned->plus(M::of($monthly, $cur));
            $list[] = [
                'key' => $debt->public_id,
                'label' => $debt->person_name,
                'kind' => $debt->kindName(),
                'balance' => $s['remaining'],
                'rate' => $debt->interest_rate !== null ? (string) $debt->interest_rate : null,
                'minimum' => $debt->minimum_payment !== null ? M::str(M::of((string) $debt->minimum_payment, $cur)) : (M::of($monthly, $cur)->isPositive() ? $monthly : null),
            ];
        }
        $result = DebtMath::strategies($list, $budget ?? M::str($planned), $cur);
        $ends = [];
        foreach ($result['strategies'] as $name => $r) {
            $ends[$name] = $r['paid_off'] && $r['months'] > 0 ? $today->startOfMonth()->addMonthsNoOverflow($r['months'])->toDateString() : null;
        }
        $saving = M::of($result['strategies']['snowball']['total_interest'], $cur)->minus(M::of($result['strategies']['avalanche']['total_interest'], $cur));

        return ['debts' => $list] + $result + ['ends' => $ends, 'saving' => M::str($saving)];
    }

    /** Planned monthly repayment of a debt: its schedule (per month) or its minimum. */
    public function monthlyPayment(Workspace $workspace, Debt $debt): string
    {
        $schedule = $this->schedules->active($debt);
        if ($schedule) {
            return DebtScheduleService::monthlyEquivalent((string) $schedule->amount, $schedule->frequency, $workspace->currency);
        }

        return M::str(M::of($debt->minimum_payment !== null ? (string) $debt->minimum_payment : '0', $workspace->currency));
    }

    /** Planned income of the current month (actual income when nothing is planned). */
    private function monthlyIncome(Workspace $workspace, CarbonImmutable $today): string
    {
        $ym = $today->format('Y-m');
        $result = app(LedgerReader::class)->result($workspace, $ym, $today);
        if (! $result->has($ym)) {
            return '0.00';
        }
        $row = $result->month($ym);

        return $row->plannedIncome !== '0.00' ? $row->plannedIncome : $row->actualIncome;
    }
}
