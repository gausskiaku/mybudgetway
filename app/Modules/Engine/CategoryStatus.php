<?php

namespace App\Modules\Engine;

use Brick\Money\Money;

/**
 * Budget alert rule (spec 12, Scenario G):
 *   Normal    below the warning threshold (default 80 %)
 *   Warning   from warning up to below exceeded (default 100 %)
 *   Full      spending equals the plan exactly (not an alert: the bill is paid)
 *   Exceeded  above the plan (above the exceeded threshold when it is higher)
 *   Unplanned actual spending with a plan of 0 (treated as exceeded)
 *   None      no plan and no spending
 * The comparison is exact: actual × 100 compared with planned × threshold.
 */
final class CategoryStatus
{
    public const NORMAL = 'normal';

    public const WARNING = 'warning';

    public const FULL = 'full';

    public const EXCEEDED = 'exceeded';

    public const UNPLANNED = 'unplanned';

    public const NONE = 'none';

    public static function evaluate(Money $planned, Money $actual, int $warnPct = 80, int $exceedPct = 100): string
    {
        if ($planned->isZero() || $planned->isNegative()) {
            return $actual->isPositive() ? self::UNPLANNED : self::NONE;
        }

        $actual100 = $actual->getAmount()->multipliedBy(100);

        if ($actual->isEqualTo($planned)) {
            return self::FULL;
        }
        $limit = $planned->getAmount()->multipliedBy($exceedPct);
        // At 100 % or more the plan must really be passed; a lower threshold still warns from that threshold.
        if ($exceedPct >= 100 ? $actual100->isGreaterThan($limit) : $actual100->isGreaterThanOrEqualTo($limit)) {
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
