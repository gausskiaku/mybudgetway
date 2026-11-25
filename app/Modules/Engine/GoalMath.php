<?php

namespace App\Modules\Engine;

use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Savings goal arithmetic (exact decimals).
 *
 *  remaining        = target − saved (never below 0)
 *  months needed    = ceil(remaining / monthly contribution)
 *  estimated month  = from month + months needed
 *  required monthly = remaining / months left, rounded UP to the cent
 */
final class GoalMath
{
    /**
     * @return array{saved: string, target: string, remaining: string, progress_pct: string, months_needed: int|null, eta_month: string|null, required_monthly: string|null, reached: bool}
     */
    public static function summary(
        string $currency,
        string $target,
        string $saved,
        ?string $monthly,
        string $fromMonth,
        ?string $targetMonth = null,
    ): array {
        $t = M::of($target, $currency);
        $s = M::of($saved, $currency);
        $remaining = $t->minus($s);
        if ($remaining->isNegative()) {
            $remaining = M::zero($currency);
        }
        // A goal without a target (0) is never "reached" and never shows 100 %.
        $noTarget = ! $t->isPositive();
        $reached = ! $noTarget && $remaining->isZero();

        $progress = $noTarget ? BigDecimal::of('0.00') : $s->getAmount()->multipliedBy(100)
            ->dividedBy($t->getAmount(), 2, RoundingMode::DOWN);
        if ($progress->isGreaterThan(100)) {
            $progress = BigDecimal::of('100.00');
        }
        if ($progress->isNegative()) {
            $progress = BigDecimal::of('0.00');
        }

        $monthsNeeded = null;
        $eta = null;
        if ($noTarget) {
            // Nothing to compute without a target.
        } elseif ($reached) {
            $monthsNeeded = 0;
            $eta = $fromMonth;
        } elseif ($monthly !== null && M::of($monthly, $currency)->isPositive()) {
            $monthsNeeded = self::monthsNeeded($remaining->getAmount(), M::of($monthly, $currency)->getAmount());
            $eta = Months::add($fromMonth, $monthsNeeded - 1);
        }

        $required = null;
        if ($targetMonth !== null && ! $reached && ! $noTarget) {
            $left = Months::diff($fromMonth, $targetMonth) + 1; // includes the current month
            $required = $left > 0
                ? (string) $remaining->getAmount()->dividedBy($left, 2, RoundingMode::UP)
                : M::str($remaining);
        }

        return [
            'saved' => M::str($s),
            'target' => M::str($t),
            'remaining' => M::str($remaining),
            'progress_pct' => (string) $progress,
            'months_needed' => $monthsNeeded,
            'eta_month' => $eta,
            'required_monthly' => $required,
            'reached' => $reached,
            'no_target' => $noTarget,
        ];
    }

    public static function monthsNeeded(BigDecimal $remaining, BigDecimal $monthly): int
    {
        return (int) (string) $remaining->dividedBy($monthly, 0, RoundingMode::CEILING);
    }
}
