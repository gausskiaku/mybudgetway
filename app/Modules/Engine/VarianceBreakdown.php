<?php

namespace App\Modules\Engine;

use App\Modules\Engine\Input\EngineInput;
use App\Modules\Engine\Input\IncomeLine;
use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use Brick\Money\Money;

/**
 * Explains the gap between the actual and the planned cumulative balance
 * at the end of $toMonth (AC − PC). Both chains start from the same opening
 * balance and include the same adjustments, so the gap is the sum over all
 * months of (AI − PI) − (AE − PE) − (AS − PS). It is split into:
 *
 *  - income_delayed:   expected income whose date has passed, not received (negative)
 *  - income_difference: every other income difference (received below/above plan, cancelled)
 *  - categories:       per category, PE_c − AE_c (negative = overspending), largest first
 *  - savings:          PS − AS
 *  - provisions:       Σ(PROV − REL): money set aside for yearly bills is
 *                      not spent, so it shows up as a positive gap
 *  - debts:            scheduled debt repayments: confirmed − planned (a
 *                      repayment not made yet shows as a positive gap)
 *  - member_paid:      shared spending paid personally by members (it did not
 *                      leave the space's account)
 *  - circles:          savings circles: turns confirmed − planned
 *  - adjustments:      always 0 (present in both chains), kept for completeness
 *
 * The parts always add up exactly to the gap.
 */
final class VarianceBreakdown
{
    /**
     * @return array{gap: string, income_difference: string, income_delayed: string, savings: string, adjustments: string, categories: list<array{key: string, label: string, amount: string}>, check: string}
     */
    public static function compute(EngineInput $input, string $toMonth, ?string $today = null): array
    {
        $cur = $input->currency;
        $today ??= $input->today ?? Months::lastDay($input->currentMonth);
        $toMonth = min($toMonth, $input->endMonth);

        $incomeDiff = M::zero($cur);
        $delayed = M::zero($cur);
        $savings = M::zero($cur);
        $debts = M::zero($cur);
        $memberPaid = M::zero($cur);
        $circles = M::zero($cur);
        /** @var array<string, Money> $cats */
        $cats = [];
        $labels = [];

        foreach (Months::between($input->startMonth, $toMonth) as $ym) {
            $month = $input->month($ym);

            foreach ($month->incomeLines as $line) {
                $planned = M::of($line->planned, $cur);
                $actual = M::of($line->actual, $cur);
                $due = $line->expectedDate ?? Months::lastDay($ym);
                if ($line->status === IncomeLine::EXPECTED && $due < $today && $actual->isZero()) {
                    $delayed = $delayed->minus($planned);
                } else {
                    $incomeDiff = $incomeDiff->plus($actual->minus($planned));
                }
            }
            $incomeDiff = $incomeDiff->plus(M::of($month->otherIncome, $cur));

            foreach ($month->expenseLines as $key => $line) {
                $cats[$key] = ($cats[$key] ?? M::zero($cur))
                    ->plus(M::of($line->planned, $cur))
                    ->minus(M::of($line->actual, $cur));
                $labels[$key] = $line->label;
            }

            $memberPaid = $memberPaid->plus(M::of($month->memberPaid, $cur));
            $circles = $circles->plus(M::of($month->circleActual, $cur))->minus(M::of($month->circlePlanned, $cur));
            $debts = $debts->plus(M::of($month->debtScheduledActual, $cur))->minus(M::of($month->debtPlanned, $cur));

            foreach ($month->savingsLines as $line) {
                $savings = $savings->plus(M::of($line->planned, $cur))->minus(M::of($line->actual, $cur));
            }
        }

        $categories = [];
        foreach ($cats as $key => $amount) {
            if (! $amount->isZero()) {
                $categories[] = ['key' => (string) $key, 'label' => $labels[$key], 'amount' => M::str($amount)];
            }
        }
        usort($categories, fn ($a, $b) => M::of($a['amount'], $cur)->abs()->compareTo(M::of($b['amount'], $cur)->abs()) * -1);

        $provisions = M::zero($cur);
        foreach (Provisions::schedule($input) as $ym => $p) {
            if ($ym <= $toMonth) {
                $provisions = $provisions->plus($p['prov'])->minus($p['rel']);
            }
        }

        $total = $incomeDiff->plus($delayed)->plus($savings)->plus($provisions)->plus($debts)->plus($memberPaid)->plus($circles);
        foreach ($cats as $amount) {
            $total = $total->plus($amount);
        }

        $result = (new FinancialEngine)->run($input->withMonths($input->months, endMonth: max($toMonth, $input->startMonth)));
        $row = $result->month($toMonth);
        $gap = M::of($row->actualClosing, $cur)->minus(M::of($row->plannedClosing, $cur));

        return [
            'gap' => M::str($gap),
            'income_difference' => M::str($incomeDiff),
            'income_delayed' => M::str($delayed),
            'savings' => M::str($savings),
            'provisions' => M::str($provisions),
            'debts' => M::str($debts),
            'member_paid' => M::str($memberPaid),
            'circles' => M::str($circles),
            'adjustments' => M::str(M::zero($cur)),
            'categories' => $categories,
            // Should always be 0.00; exposed so callers and tests can assert it.
            'check' => M::str($gap->minus($total)),
        ];
    }

    /**
     * The lines to display: the non-zero parts, the $limit largest category
     * differences, and one "other differences" line with everything else, so
     * the displayed list always adds up exactly to the gap.
     *
     * @param  array{gap: string, income_difference: string, income_delayed: string, savings: string, categories: list<array{key: string, label: string, amount: string}>}  $variance
     * @return list<array{type: string, label: ?string, amount: string}>
     */
    public static function displayItems(array $variance, string $currency, int $limit = 4): array
    {
        $items = [];
        $shown = M::zero($currency);
        foreach (['income_difference', 'income_delayed', 'savings', 'provisions', 'debts', 'member_paid', 'circles'] as $part) {
            if (! M::of($variance[$part] ?? '0', $currency)->isZero()) {
                $items[] = ['type' => $part, 'label' => null, 'amount' => $variance[$part]];
                $shown = $shown->plus(M::of($variance[$part], $currency));
            }
        }
        foreach (array_slice($variance['categories'], 0, $limit) as $c) {
            $items[] = ['type' => str_starts_with($c['amount'], '-') ? 'overspent' : 'underspent', 'label' => $c['label'], 'amount' => $c['amount']];
            $shown = $shown->plus(M::of($c['amount'], $currency));
        }
        $rest = M::of($variance['gap'], $currency)->minus($shown);
        if (! $rest->isZero()) {
            $items[] = ['type' => 'other', 'label' => null, 'amount' => M::str($rest)];
        }

        return $items;
    }
}
