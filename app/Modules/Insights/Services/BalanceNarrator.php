<?php

namespace App\Modules\Insights\Services;

use App\Modules\Engine\Result\MonthResult;
use App\Modules\Engine\Support\Months;
use App\Modules\Shared\Support\Format;
use Brick\Math\BigDecimal;

/**
 * Explains a month in plain words ("January created a deficit of 1,000,
 * carried into February"). Uses actual figures for past months and the
 * projection for the current and future months.
 */
class BalanceNarrator
{
    public static function sentence(MonthResult $row, string $currency): string
    {
        $opening = BigDecimal::of($row->isPast() ? $row->actualOpening : $row->projectedOpening);
        $closing = BigDecimal::of($row->isPast() ? $row->actualClosing : $row->projectedClosing);
        $result = $closing->minus($opening);

        $params = [
            'month' => Format::month($row->month.'-01'),
            'next' => Format::month(Months::add($row->month, 1).'-01'),
            'result' => Format::money((string) $result->abs(), $currency),
            'closing' => Format::money((string) $closing->abs(), $currency),
        ];

        $key = match (true) {
            $result->isNegative() && $opening->isNegative() => 'increased_deficit',
            $result->isNegative() && $closing->isNegative() => 'created_deficit',
            $result->isNegative() => 'used_surplus',
            $result->isPositive() && $opening->isNegative() && $closing->isNegative() => 'reduced_deficit',
            $result->isPositive() && $opening->isNegative() => 'eliminated_deficit',
            $result->isPositive() => 'added_surplus',
            default => $closing->isNegative() ? 'flat_deficit' : 'flat',
        };

        $prefix = $row->isPast() ? 'past' : 'future';

        return __("dashboard.narrative.{$prefix}.{$key}", $params);
    }
}
