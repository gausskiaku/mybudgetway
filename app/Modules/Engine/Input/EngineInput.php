<?php

namespace App\Modules\Engine\Input;

use InvalidArgumentException;

/**
 * Pure input of the financial engine. No database, no framework.
 *
 * Months are 'Y-m' strings. Months missing from $months are treated as
 * empty (zeros) but still produce a row with the balance carried forward.
 */
final class EngineInput
{
    /**
     * @param  array<string, MonthInput>  $months  keyed by 'Y-m'
     */
    public function __construct(
        public readonly string $currency,
        public readonly string $openingBalance,
        public readonly string $startMonth,
        public readonly string $endMonth,
        public readonly string $currentMonth,
        public readonly array $months = [],
        public readonly int $warnPct = 80,
        public readonly int $exceedPct = 100,
        public readonly ?string $today = null, // Y-m-d, used for delayed income
        /** @var array<string, ProvisionLine> yearly bills provisioned monthly */
        public readonly array $provisions = [],
    ) {
        foreach ([$startMonth, $endMonth, $currentMonth] as $m) {
            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) {
                throw new InvalidArgumentException("Invalid month: {$m}");
            }
        }
        if ($endMonth < $startMonth) {
            throw new InvalidArgumentException('End month is before start month.');
        }
        if ($exceedPct <= $warnPct) {
            throw new InvalidArgumentException('Exceeded threshold must be above warning threshold.');
        }
    }

    public function month(string $ym): MonthInput
    {
        return $this->months[$ym] ?? MonthInput::empty();
    }

    /**
     * Same input with other months (used by what-if scenarios).
     *
     * @param  array<string, MonthInput>  $months
     */
    public function withMonths(array $months, ?string $openingBalance = null, ?string $startMonth = null, ?string $endMonth = null): self
    {
        return new self(
            $this->currency,
            $openingBalance ?? $this->openingBalance,
            $startMonth ?? $this->startMonth,
            $endMonth ?? $this->endMonth,
            $this->currentMonth,
            $months,
            $this->warnPct,
            $this->exceedPct,
            $this->today,
            $this->provisions,
        );
    }
}
