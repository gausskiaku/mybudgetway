<?php

namespace App\Modules\Engine;

use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;

/**
 * Net worth month by month: what you own (accounts and property, valued by
 * hand) minus what you owe (debts still to repay).
 *
 *  - An asset keeps its last known value until a new value is entered
 *    (a house valued in January is still worth that in March).
 *  - An asset has no value before its first valuation.
 *  - A debt counts from the month it starts, for what is left to repay at
 *    the end of each month (principal only); a cancelled debt stops
 *    counting from the month it was cancelled. Money owed to me is not
 *    added (prudence: only what I owe is subtracted).
 */
final class NetWorth
{
    /**
     * @param  array<string, array<string, string>>  $assetValues  asset key => [Y-m => value]
     * @param  list<array{amount: string, started_on: string, payments: list<array{date: string, principal: string}>, closed_on: ?string}>  $debts  debts I owe
     * @return array<string, array{month: string, assets: string, liabilities: string, net: string, by_asset: array<string, ?string>}>
     */
    public static function months(string $from, string $to, array $assetValues, array $debts, string $currency): array
    {
        $out = [];
        foreach (Months::between($from, $to) as $ym) {
            $assets = M::zero($currency);
            $byAsset = [];
            foreach ($assetValues as $key => $values) {
                $value = self::valueAt($values, $ym);
                $byAsset[(string) $key] = $value;
                if ($value !== null) {
                    $assets = $assets->plus(M::of($value, $currency));
                }
            }
            $end = Months::lastDay($ym);
            $liabilities = M::zero($currency);
            foreach ($debts as $d) {
                $liabilities = $liabilities->plus(M::of(self::remainingAt($d, $end, $currency), $currency));
            }
            $out[$ym] = [
                'month' => $ym,
                'assets' => M::str($assets),
                'liabilities' => M::str($liabilities),
                'net' => M::str($assets->minus($liabilities)),
                'by_asset' => $byAsset,
            ];
        }

        return $out;
    }

    /**
     * Last value entered on or before the month (null before the first one).
     *
     * @param  array<string, string>  $values  Y-m => value
     */
    public static function valueAt(array $values, string $ym): ?string
    {
        $best = null;
        $bestMonth = null;
        foreach ($values as $m => $v) {
            if ($m <= $ym && ($bestMonth === null || $m > $bestMonth)) {
                $best = $v;
                $bestMonth = $m;
            }
        }

        return $best;
    }

    /**
     * What is left to repay on a debt at the end of a day (Y-m-d), never below zero.
     *
     * @param  array{amount: string, started_on: string, payments: list<array{date: string, principal: string}>, closed_on: ?string}  $debt
     */
    public static function remainingAt(array $debt, string $date, string $currency): string
    {
        if ($debt['started_on'] > $date || ($debt['closed_on'] !== null && $debt['closed_on'] <= $date)) {
            return M::str(M::zero($currency));
        }
        $left = M::of($debt['amount'], $currency);
        foreach ($debt['payments'] as $p) {
            if ($p['date'] <= $date) {
                $left = $left->minus(M::of($p['principal'], $currency));
            }
        }

        return M::str($left->isNegative() ? M::zero($currency) : $left);
    }
}
