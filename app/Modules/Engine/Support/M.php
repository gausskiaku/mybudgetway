<?php

namespace App\Modules\Engine\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Context\CustomContext;
use Brick\Money\Money;

/**
 * Tiny helpers around brick/money. Every amount is an exact decimal with
 * the currency's precision (cents); no float is ever involved.
 */
final class M
{
    /**
     * Every amount uses two decimals, whatever the currency's own precision
     * (DECIMAL(15,2) in the database). More decimals throw instead of rounding.
     */
    public static function of(string|int|BigDecimal|null $amount, string $currency): Money
    {
        return Money::of($amount ?? '0', $currency, new CustomContext(2));
    }

    public static function zero(string $currency): Money
    {
        return Money::zero($currency, new CustomContext(2));
    }

    public static function str(Money $money): string
    {
        return (string) $money->getAmount();
    }

    public static function max(Money $a, Money $b): Money
    {
        return $a->isGreaterThanOrEqualTo($b) ? $a : $b;
    }

    /**
     * actual / planned × 100, two decimals (half up). Null when planned is 0.
     */
    public static function percent(Money $part, Money $whole): ?string
    {
        if ($whole->isZero()) {
            return null;
        }

        return (string) $part->getAmount()->multipliedBy(100)
            ->dividedBy($whole->getAmount(), 2, RoundingMode::HALF_UP);
    }

    /**
     * Applies a percentage change, rounded half up to the cent (the only
     * place where rounding can occur).
     */
    public static function applyPercent(Money $money, string $percent): Money
    {
        $factor = BigDecimal::of($percent)->dividedBy(100, 10, RoundingMode::HALF_UP);
        $delta = $money->getAmount()->multipliedBy($factor)->toScale(2, RoundingMode::HALF_UP);

        return $money->plus($delta);
    }
}
