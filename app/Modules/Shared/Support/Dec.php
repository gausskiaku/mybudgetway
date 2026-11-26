<?php

namespace App\Modules\Shared\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Database\Query\Builder as BuilderContract;
use Illuminate\Validation\ValidationException;

/**
 * Exact decimal helpers for the database boundary.
 *
 * Laravel's ->sum() converts DECIMAL results to float; never use it on money.
 * Dec::sum() keeps MySQL's exact decimal string.
 */
class Dec
{
    public static function sum(BuilderContract $query, string $column = 'amount'): string
    {
        $value = (clone $query)->selectRaw('COALESCE(SUM('.$column.'), 0) as dec_total')->value('dec_total');

        return self::normalize($value);
    }

    public static function normalize(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '0.00';
        }

        return (string) BigDecimal::of((string) $value)->toScale(2, RoundingMode::UNNECESSARY);
    }

    /**
     * Parses an annual rate in % ("19,99", "4.5 %"): 0 to 100, up to 4
     * decimals. Null when empty.
     */
    public static function parseRate(?string $input, string $field = 'interest_rate'): ?string
    {
        $clean = str_replace([' ', "\u{00A0}", "\u{202F}", '%', ','], ['', '', '', '', '.'], trim((string) $input));
        if ($clean === '') {
            return null;
        }
        if (! preg_match('/^\d{1,3}(\.\d{1,4})?$/', $clean) || BigDecimal::of($clean)->isGreaterThan(100)) {
            throw ValidationException::withMessages([$field => __('debts.errors.rate')]);
        }

        return (string) BigDecimal::of($clean)->toScale(4);
    }

    /**
     * Parses a user amount. Accepts "1 234,56", "1234.56" and simple sums
     * such as "12+8+30" (the Excel habit). Returns an exact string with two
     * decimals, or throws a translated validation error.
     */
    public static function parseUserAmount(?string $input, string $field = 'amount', bool $allowNegative = false, bool $allowZero = false): string
    {
        $raw = trim((string) $input);
        // One parser for every money field: spaces / non-breaking spaces as
        // thousands separators, comma or dot as decimal mark, leading minus
        // (also the typographic "−"), currency symbols ignored.
        $clean = str_replace(["\u{00A0}", "\u{202F}", "\u{2009}", ' ', "'", '$', '€', '£'], '', $raw);
        $clean = str_replace(["\u{2212}", "\u{2013}"], '-', $clean);
        $clean = preg_replace('/^(-?)(CA|US|CHF|MAD|F?CFA)/i', '$1', $clean);

        $lastComma = strrpos($clean, ',');
        $lastDot = strrpos($clean, '.');
        if ($lastComma !== false && ($lastDot === false || $lastComma > $lastDot)) {
            // "1 234,56" or "1.234,56": the comma is the decimal mark.
            $clean = str_replace(['.', ','], ['', '.'], $clean);
        } else {
            // "1,234.56": the comma groups thousands.
            $clean = str_replace(',', '', $clean);
        }

        if ($clean === '' || ! preg_match('/^[+\-]?\d+(\.\d{1,2})?([+\-]\d+(\.\d{1,2})?)*$/', $clean)) {
            throw ValidationException::withMessages([$field => __('ledger.errors.amount_format')]);
        }

        preg_match_all('/[+\-]?\d+(?:\.\d{1,2})?/', $clean, $parts);
        $total = BigDecimal::zero();
        foreach ($parts[0] as $part) {
            $total = $total->plus(BigDecimal::of($part));
        }

        if (! $allowNegative && ($total->isNegative() || ($total->isZero() && ! $allowZero))) {
            throw ValidationException::withMessages([$field => __('ledger.errors.amount_positive')]);
        }
        if ($total->abs()->isGreaterThan('9999999999999.99')) {
            throw ValidationException::withMessages([$field => __('ledger.errors.amount_too_large')]);
        }

        return (string) $total->toScale(2);
    }
}
