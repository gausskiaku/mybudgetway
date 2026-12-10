<?php

namespace App\Modules\Shared\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use NumberFormatter;

/**
 * Display formatting only. Amounts arrive as exact decimal strings computed
 * by the engine; formatting never feeds back into calculations.
 */
class Format
{
    private static function intlLocale(): string
    {
        return app()->getLocale() === 'fr' ? 'fr_CA' : 'en_CA';
    }

    /**
     * $whole: rounded to the unit, without cents (summaries read at a glance).
     */
    public static function money(string|int|BigDecimal|null $amount, string $currency = 'CAD', bool $signed = false, bool $whole = false): string
    {
        $value = BigDecimal::of((string) ($amount ?? '0'))->toScale($whole ? 0 : 2, RoundingMode::HALF_UP);

        $formatter = new NumberFormatter(self::intlLocale(), NumberFormatter::CURRENCY);
        if ($whole) {
            $formatter->setAttribute(NumberFormatter::FRACTION_DIGITS, 0);
        }
        $text = $formatter->formatCurrency((float) (string) $value->abs(), $currency);
        // (float) is used for display only, on a value already rounded to the cent.

        // A bare "$" is ambiguous (CAD or USD): say which one.
        if ($currency === 'CAD' && ! str_contains($text, 'CA')) {
            $text = app()->getLocale() === 'fr' ? str_replace('$', "$\u{00A0}CA", $text) : str_replace('$', 'CA$', $text);
        }

        // Congolese franc: written FC locally.
        if ($currency === 'CDF') {
            $text = trim(str_replace('CDF', 'FC', $text));
        }

        if ($value->isNegative()) {
            return '−'.$text;
        }
        if ($signed && $value->isPositive()) {
            return '+'.$text;
        }

        return $text;
    }

    public static function number(string|BigDecimal|null $amount): string
    {
        $value = BigDecimal::of((string) ($amount ?? '0'))->toScale(2, RoundingMode::HALF_UP);
        $formatter = new NumberFormatter(self::intlLocale(), NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, 2);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, 2);

        return ($value->isNegative() ? '−' : '').$formatter->format((float) (string) $value->abs());
    }

    /**
     * An amount to prefill an input with, in the person's format and without
     * thousands separators: "1200,50" in French, "1200.50" in English.
     * Dec::parseUserAmount reads both.
     */
    public static function input(string|BigDecimal|null $amount): string
    {
        if ($amount === null || $amount === '') {
            return '';
        }
        $value = (string) BigDecimal::of((string) $amount)->toScale(2, RoundingMode::HALF_UP);
        $decimal = (new NumberFormatter(self::intlLocale(), NumberFormatter::DECIMAL))->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL);

        return str_replace('.', $decimal, $value);
    }

    public static function percent(?string $pct): string
    {
        if ($pct === null) {
            return '—';
        }

        return BigDecimal::of($pct)->toScale(0, RoundingMode::HALF_UP).' %';
    }

    /**
     * A percentage with its decimals (interest rates, shares): "19,99 %",
     * "58,23 %", "4,5 %", "50 %". Trailing zeros dropped, never rounded
     * beyond two decimals.
     */
    public static function rate(?string $pct): string
    {
        if ($pct === null || $pct === '') {
            return '—';
        }
        $value = rtrim(rtrim((string) BigDecimal::of($pct)->toScale(2, RoundingMode::HALF_UP), '0'), '.');
        $decimal = app()->getLocale() === 'fr' ? ',' : '.';

        return str_replace('.', $decimal, $value).' %';
    }

    public static function month(CarbonImmutable|string $month, bool $short = false): string
    {
        $date = $month instanceof CarbonImmutable ? $month : CarbonImmutable::parse($month);

        return $date->locale(app()->getLocale())->translatedFormat($short ? 'M Y' : 'F Y');
    }

    public static function date(CarbonImmutable|string|null $date): string
    {
        if ($date === null) {
            return '';
        }
        $d = $date instanceof CarbonImmutable ? $date : CarbonImmutable::parse($date);

        $format = match (settings('locale.date_format')) {
            'dmy' => 'd/m/Y',
            'ymd' => 'Y-m-d',
            default => app()->getLocale() === 'fr' ? 'j M Y' : 'M j, Y',
        };

        return $d->locale(app()->getLocale())->translatedFormat($format);
    }
}
