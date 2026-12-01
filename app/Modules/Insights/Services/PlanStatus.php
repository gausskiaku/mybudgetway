<?php

namespace App\Modules\Insights\Services;

use App\Modules\Engine\Result\MonthResult;
use Brick\Math\BigDecimal;

/**
 * Headline "ahead / behind the plan" for a month. During a month, budget not
 * spent yet is not an advance: the comparison uses the PROJECTED month end
 * (what will most likely be left) against the PLANNED month end. Finished
 * months compare the actual month end with the plan.
 */
final class PlanStatus
{
    public const AHEAD = 'ahead';

    public const BEHIND = 'behind';

    public const ON_PLAN = 'on';

    /**
     * @return array{basis: string, diff: string, status: string}
     */
    public static function headline(MonthResult $row): array
    {
        $basis = $row->isPast() ? 'actual' : 'projected';
        $end = $basis === 'actual' ? $row->actualClosing : $row->projectedClosing;
        // The reserve of yearly bills is in the account, not an advance on the plan.
        $held = array_reduce($row->provisionLines, fn (BigDecimal $c, array $l) => $c->plus($l['reserve'])->minus($l['release']), BigDecimal::zero());
        $diff = BigDecimal::of($end)->minus($row->plannedClosing)->minus($held)->toScale(2);

        return [
            'basis' => $basis,
            'diff' => (string) $diff,
            'status' => $diff->isPositive() ? self::AHEAD : ($diff->isNegative() ? self::BEHIND : self::ON_PLAN),
        ];
    }
}
