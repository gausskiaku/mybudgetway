<?php

namespace App\Modules\Engine;

use App\Modules\Engine\Support\M;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Sharing household spending between members ("who owes what").
 *
 * Rules:
 *  equal    50/50 (or 1/n): every member weighs 1
 *  percent  percentages typed by hand, they must total exactly 100
 *  income   in proportion of each member's income
 *  fixed    fixed contributions (2 300 and 1 650): the percentages are
 *           computed from the amounts (2 300 ÷ 3 950 = 58.23 %)
 *
 * Every share is rounded half up to the cent and the last member receives
 * what is left, so the shares always add up exactly to the total.
 */
final class Split
{
    public const EQUAL = 'equal';

    public const PERCENT = 'percent';

    public const INCOME = 'income';

    public const FIXED = 'fixed';

    /** Everything is shared: nobody owes anybody anything. */
    public const POOL = 'pool';

    public const MODES = [self::EQUAL, self::POOL, self::PERCENT, self::INCOME, self::FIXED];

    /**
     * Weight of each member under a rule. Missing or negative values weigh 0;
     * when nobody weighs anything the split falls back to equal shares.
     *
     * @param  array<string, string|null>  $values  keyed by member
     * @return array<string, string> weights keyed by member
     */
    public static function weights(string $mode, array $values): array
    {
        if (! in_array($mode, self::MODES, true)) {
            throw new InvalidArgumentException("Unknown split mode: {$mode}");
        }
        $out = [];
        foreach ($values as $member => $value) {
            $v = in_array($mode, [self::EQUAL, self::POOL], true) ? BigDecimal::one() : BigDecimal::of($value === null || $value === '' ? '0' : $value);
            $out[(string) $member] = (string) ($v->isNegative() ? BigDecimal::zero() : $v);
        }
        $total = array_reduce($out, fn (BigDecimal $c, string $w) => $c->plus($w), BigDecimal::zero());
        if ($out !== [] && $total->isZero()) {
            return array_map(fn () => '1', $out);
        }

        return $out;
    }

    /**
     * True when typed percentages total exactly 100.
     *
     * @param  array<string, string|null>  $values
     */
    public static function percentagesValid(array $values): bool
    {
        $total = BigDecimal::zero();
        foreach ($values as $v) {
            if ($v === null || $v === '' || BigDecimal::of($v)->isNegative()) {
                return false;
            }
            $total = $total->plus($v);
        }

        return $total->isEqualTo(100);
    }

    /**
     * Each member's percentage, two decimals, the last one taking the rest so
     * the list totals exactly 100.00 (58.23 / 41.77).
     *
     * @param  array<string, string>  $weights
     * @return array<string, string>
     */
    public static function percentages(array $weights): array
    {
        return self::distribute('100', $weights);
    }

    /**
     * Shares of an amount (cents), the last member taking the rest.
     *
     * @param  array<string, string>  $weights
     * @return array<string, string>
     */
    public static function allocate(string $total, array $weights, string $currency): array
    {
        $shares = self::distribute(M::str(M::of($total, $currency)), $weights);

        return array_map(fn ($s) => M::str(M::of($s, $currency)), $shares);
    }

    /**
     * What each member paid minus their share (positive: paid more than
     * their share). The balances always total zero.
     *
     * @param  array<string, string>  $paid  keyed by member
     * @param  array<string, string>  $weights
     * @param  array<string, string>  $settled  signed settlements already recorded (+ sent, − received)
     * @return array{paid_total: string, shares: array<string, string>, balances: array<string, string>, transfers: list<array{from: string, to: string, amount: string}>}
     */
    public static function balances(array $paid, array $weights, string $currency, array $settled = []): array
    {
        $total = M::zero($currency);
        foreach ($weights as $member => $w) {
            $total = $total->plus(M::of($paid[$member] ?? '0', $currency));
        }
        $shares = self::allocate(M::str($total), $weights, $currency);
        $balances = [];
        foreach ($weights as $member => $w) {
            $balances[$member] = M::str(M::of($paid[$member] ?? '0', $currency)
                ->minus(M::of($shares[$member], $currency))
                ->plus(M::of($settled[$member] ?? '0', $currency)));
        }

        return ['paid_total' => M::str($total), 'shares' => $shares, 'balances' => $balances, 'transfers' => self::transfers($balances, $currency)];
    }

    /**
     * The fewest simple transfers that bring every balance back to zero:
     * the member who owes the most pays the member owed the most, and so on.
     *
     * @param  array<string, string>  $balances
     * @return list<array{from: string, to: string, amount: string}>
     */
    public static function transfers(array $balances, string $currency): array
    {
        $creditors = [];
        $debtors = [];
        foreach ($balances as $member => $b) {
            $m = M::of($b, $currency);
            if ($m->isPositive()) {
                $creditors[(string) $member] = $m;
            } elseif ($m->isNegative()) {
                $debtors[(string) $member] = $m->negated();
            }
        }
        $out = [];
        while ($creditors !== [] && $debtors !== []) {
            uasort($creditors, fn ($a, $b) => $b->compareTo($a));
            uasort($debtors, fn ($a, $b) => $b->compareTo($a));
            $to = array_key_first($creditors);
            $from = array_key_first($debtors);
            $amount = M::max($creditors[$to], $debtors[$from])->isEqualTo($creditors[$to]) ? $debtors[$from] : $creditors[$to];
            $out[] = ['from' => (string) $from, 'to' => (string) $to, 'amount' => M::str($amount)];
            $creditors[$to] = $creditors[$to]->minus($amount);
            $debtors[$from] = $debtors[$from]->minus($amount);
            if ($creditors[$to]->isZero()) {
                unset($creditors[$to]);
            }
            if ($debtors[$from]->isZero()) {
                unset($debtors[$from]);
            }
        }

        return $out;
    }

    /**
     * @param  array<string, string>  $weights
     * @return array<string, string>
     */
    private static function distribute(string $total, array $weights): array
    {
        if ($weights === []) {
            return [];
        }
        $sum = array_reduce($weights, fn (BigDecimal $c, string $w) => $c->plus($w), BigDecimal::zero());
        if ($sum->isZero()) {
            $weights = array_map(fn () => '1', $weights);
            $sum = BigDecimal::of(count($weights));
        }
        $total = BigDecimal::of($total);
        $out = [];
        $given = BigDecimal::zero();
        // The remainder goes to the last one who shares (never to someone who weighs nothing).
        $last = array_key_last(array_filter($weights, fn (string $w) => ! BigDecimal::of($w)->isZero()));
        foreach ($weights as $member => $w) {
            if ($member === $last) {
                $out[(string) $member] = '';

                continue;
            }
            $share = $total->multipliedBy($w)->dividedBy($sum, 2, RoundingMode::HALF_UP);
            $out[(string) $member] = (string) $share;
            $given = $given->plus($share);
        }
        $out[(string) $last] = (string) $total->minus($given)->toScale(2);

        return $out;
    }
}
