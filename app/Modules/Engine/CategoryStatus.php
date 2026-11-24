<?php

namespace App\Modules\Engine;

use Brick\Money\Money;

/**
 * Budget alert rule (spec 12, Scenario G):
 *   Normal    below the warning threshold (default 80 %)
 *   Warning   from warning up to below exceeded (default 100 %)
 *   Exceeded  at or above the exceeded threshold
 *   Unplanned actual spending with a plan of 0 (treated as exceeded)
 *   None      no plan and no spending
 * The comparison is exact: actual × 100 ≥ planned × threshold.
 */
final class CategoryStatus
{
    public const NORMAL = 'normal';

    public const WARNING = 'warning';

    public const EXCEEDED = 'exceeded';

    public const UNPLANNED = 'unplanned';

    public const NONE = 'none';

    public static function evaluate(Money $planned, Money $actual, int $warnPct = 80, int $exceedPct = 100): string
    {
        if ($planned->isZero() || $planned->isNegative()) {
            return $actual->isPositive() ? self::UNPLANNED : self::NONE;
        }

        $actual100 = $actual->getAmount()->multipliedBy(100);

        if ($actual100->isGreaterThanOrEqualTo($planned->getAmount()->multipliedBy($exceedPct))) {
            return self::EXCEEDED;
        }
        if ($actual100->isGreaterThanOrEqualTo($planned->getAmount()->multipliedBy($warnPct))) {
            return self::WARNING;
        }

        return self::NORMAL;
    }

    public static function isAlert(string $status): bool
    {
        return in_array($status, [self::WARNING, self::EXCEEDED, self::UNPLANNED], true);
    }
}
