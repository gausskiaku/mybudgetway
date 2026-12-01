<?php

namespace App\Modules\Engine;

use App\Modules\Engine\Result\EngineResult;
use App\Modules\Engine\Support\M;
use Brick\Math\RoundingMode;

/**
 * Overall warnings shown once on the dashboard (never as repeated
 * notifications). Returns codes with parameters; the UI translates them.
 */
final class Warnings
{
    public const PLAN_OVER_INCOME = 'plan_over_income';

    public const PROJECTED_NEGATIVE = 'projected_negative';

    public const FIRST_DEFICIT = 'first_deficit';

    public const ACTUAL_OVER_RESOURCES = 'actual_over_resources';

    public const GAP = 'gap';

    /**
     * @return list<array{code: string, params: array<string, string>}>
     */
    public static function for(EngineResult $result, string $month, string $gapAmount = '500', int $gapPct = 10): array
    {
        if (! $result->has($month)) {
            return [];
        }

        $cur = $result->currency;
        $row = $result->month($month);
        $out = [];

        $plannedOut = M::of($row->plannedExpenses, $cur)->plus(M::of($row->plannedSavings, $cur));
        // The same sum as "left to assign": a yearly bill paid by its reserve is no overrun.
        $plannedOut = $plannedOut->plus(M::of($row->plannedProvisions, $cur))->minus(M::of($row->provisionRelease, $cur))
            ->minus(M::of($row->scheduledDebt, $cur))->minus(M::of($row->circlePlanned, $cur))->minus(M::of($row->circleReserve, $cur));
        if ($plannedOut->isGreaterThan(M::of($row->plannedIncome, $cur))) {
            $out[] = ['code' => self::PLAN_OVER_INCOME, 'params' => [
                'amount' => M::str($plannedOut->minus(M::of($row->plannedIncome, $cur))),
            ]];
        }

        if (! $row->isPast() && M::of($row->projectedClosing, $cur)->isNegative()) {
            $out[] = ['code' => self::PROJECTED_NEGATIVE, 'params' => ['amount' => $row->projectedClosing]];
        }

        $first = $result->firstProjectedDeficit($month, 12);
        if ($first !== null && $first !== $month) {
            $out[] = ['code' => self::FIRST_DEFICIT, 'params' => [
                'month' => $first,
                'amount' => $result->month($first)->projectedClosing,
            ]];
        }

        if (! $row->isFuture()) {
            $resources = M::of($row->actualOpening, $cur)->plus(M::of($row->actualIncome, $cur));
            if (M::of($row->actualExpenses, $cur)->isGreaterThan($resources)) {
                $out[] = ['code' => self::ACTUAL_OVER_RESOURCES, 'params' => [
                    'amount' => M::str(M::of($row->actualExpenses, $cur)->minus($resources)),
                ]];
            }

            // Same figure as the "Planned vs actual" card: the projected month end
            // during the month, the actual month end once it is over.
            $end = $row->isPast() ? $row->actualClosing : $row->projectedClosing;
            $gap = M::of($end, $cur)->minus(M::of($row->plannedClosing, $cur))->minus(Provisions::held($row, $cur));
            $plannedAbs = M::of($row->plannedClosing, $cur)->abs();
            $overAmount = $gap->abs()->isGreaterThanOrEqualTo(M::of($gapAmount, $cur));
            $overPct = ! $plannedAbs->isZero() && $gap->abs()->getAmount()->multipliedBy(100)
                ->dividedBy($plannedAbs->getAmount(), 2, RoundingMode::HALF_UP)->isGreaterThanOrEqualTo($gapPct);
            if ($overAmount && ($overPct || $plannedAbs->isZero())) {
                $out[] = ['code' => self::GAP, 'params' => ['amount' => M::str($gap), 'basis' => $row->isPast() ? 'actual' : 'projected']];
            }
        }

        // Most important first: the dashboard shows one, the others collapsed.
        $priority = [self::PROJECTED_NEGATIVE => 0, self::ACTUAL_OVER_RESOURCES => 1, self::FIRST_DEFICIT => 2, self::PLAN_OVER_INCOME => 3, self::GAP => 4];
        usort($out, fn ($a, $b) => $priority[$a['code']] <=> $priority[$b['code']]);

        return $out;
    }
}
