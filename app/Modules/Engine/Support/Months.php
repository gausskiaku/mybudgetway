<?php

namespace App\Modules\Engine\Support;

/**
 * Month arithmetic on 'Y-m' strings, without any date library.
 */
final class Months
{
    public static function add(string $ym, int $n): string
    {
        [$y, $m] = array_map('intval', explode('-', $ym));
        $index = $y * 12 + ($m - 1) + $n;

        return sprintf('%04d-%02d', intdiv($index, 12), $index % 12 + 1);
    }

    public static function diff(string $from, string $to): int
    {
        [$y1, $m1] = array_map('intval', explode('-', $from));
        [$y2, $m2] = array_map('intval', explode('-', $to));

        return ($y2 * 12 + $m2) - ($y1 * 12 + $m1);
    }

    /**
     * @return list<string>
     */
    public static function between(string $from, string $to): array
    {
        $out = [];
        for ($m = $from; $m <= $to; $m = self::add($m, 1)) {
            $out[] = $m;
        }

        return $out;
    }

    public static function lastDay(string $ym): string
    {
        [$y, $m] = array_map('intval', explode('-', $ym));

        return sprintf('%04d-%02d-%02d', $y, $m, (int) gmdate('t', gmmktime(0, 0, 0, $m, 1, $y)));
    }
}
