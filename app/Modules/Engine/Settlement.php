<?php

namespace App\Modules\Engine;

use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Brick\Math\Exception\MathException;
use InvalidArgumentException;
use LogicException;

/**
 * Month-end settlement of a shared budget ("péréquation").
 *
 * Each member owes the budget their contribution (their planned income)
 * and pays expenses from their own money during the month. Lines shared in
 * equal parts (personal allowance, charity) count as paid by each member
 * for their part. At closing:
 *
 *   position = paid + equal parts − contribution
 *   credit   = what the family already owed them + position
 *
 * A positive credit is money the member advanced (the family owes it to
 * them); a negative one is family money the member still holds. The cash
 * the family has (the cash box + what members hold) first pays back what it
 * owes, in proportion of each credit; what is left stays in the cash box,
 * held by its keeper (a member, or the joint account: null). When the cash
 * does not cover everything, the rest is carried over as "the family owes
 * X to Y". At closing, part of a surplus can be handed out (to members, to
 * a goal); the rest stays in the cash box for the months ahead.
 *
 * Strict mode: the overspending of the month (spent more than the
 * contributions) is attributed to those who spent more than their
 * contribution, in proportion of their excess, and added to their
 * contribution of the next month ("catch_up") so they make it up.
 *
 * Every amount is computed in integer cents; nothing is ever lost: the
 * cents left by a division go to the largest remainders (then the first
 * members), and the totals are checked before returning.
 */
final class Settlement
{
    /** The joint account, as a party of a transfer. */
    public const JOINT = '__joint__';

    /**
     * @param  array{
     *   members: list<string>,
     *   due: array<string, string>,
     *   paid: array<string, string>,
     *   equal_lines?: list<array{key: string, label: string, amount: string, member?: ?string}>,
     *   owed_before?: array<string, string>,
     *   cash_before?: string,
     *   catch_up?: array<string, string>,
     *   withdrawals?: string,
     *   allocations?: list<array{to: string, amount: string, label?: string}>,
     *   keeper?: ?string,
     *   previous_keeper?: ?string,
     *   strict?: bool,
     * }  $in
     * @return array{
     *   members: array<string, array{due: string, paid: string, equal: string, position: string, owed_before: string, credit: string, strict_share: string, repaid: string, owed_after: string}>,
     *   equal_lines: list<array{key: string, label: string, amount: string, shares: array<string, string>}>,
     *   totals: array{due: string, paid: string, equal: string, spent: string, result: string},
     *   cash_before: string, withdrawals: string, cash_after: string, deficit_after: string, keeper: ?string, strict: bool,
     *   transfers: list<array{from: string, to: string, amount: string}>,
     * }
     */
    public static function close(array $in): array
    {
        $members = array_values(array_map('strval', $in['members'] ?? []));
        if ($members === [] || count(array_unique($members)) !== count($members) || in_array(self::JOINT, $members, true)) {
            throw new InvalidArgumentException('Members must be a non-empty list of distinct keys.');
        }
        foreach (['due', 'paid', 'owed_before', 'catch_up'] as $field) {
            foreach (array_keys($in[$field] ?? []) as $k) {
                if (! in_array((string) $k, $members, true)) {
                    throw new InvalidArgumentException("Unknown member {$k} in {$field}.");
                }
            }
        }
        $keeper = $in['keeper'] ?? null;
        if ($keeper !== null && ! in_array($keeper, $members, true)) {
            throw new InvalidArgumentException('The cash box keeper must be a member or the joint account.');
        }
        // Who holds the cash box carried from the previous closing (the
        // keeper may have changed since): by default the current keeper.
        $previousKeeper = array_key_exists('previous_keeper', $in) ? $in['previous_keeper'] : $keeper;
        if ($previousKeeper !== null && ! in_array($previousKeeper, $members, true)) {
            throw new InvalidArgumentException('The previous cash box keeper must be a member or the joint account.');
        }
        $strict = (bool) ($in['strict'] ?? false);

        $due = $paid = $owedBefore = $catchUp = [];
        foreach ($members as $k) {
            $catchUp[$k] = self::cents($in['catch_up'][$k] ?? '0');
            $due[$k] = self::cents($in['due'][$k] ?? '0') + $catchUp[$k];
            $paid[$k] = self::cents($in['paid'][$k] ?? '0'); // may be negative after refunds
            $owedBefore[$k] = self::cents($in['owed_before'][$k] ?? '0');
            if ($due[$k] < 0 || $owedBefore[$k] < 0 || $catchUp[$k] < 0) {
                throw new InvalidArgumentException('Contributions and carried amounts cannot be negative.');
            }
        }
        $cashBefore = self::cents($in['cash_before'] ?? '0');
        $withdrawals = self::cents($in['withdrawals'] ?? '0');
        if ($cashBefore < 0 || $withdrawals < 0 || $withdrawals > $cashBefore) {
            throw new InvalidArgumentException('Withdrawals cannot exceed the cash box.');
        }
        if ($cashBefore > 0 && array_sum($owedBefore) > 0) {
            throw new InvalidArgumentException('The cash box and a carried deficit cannot exist together.');
        }

        // Lines shared in equal parts: each member is deemed to have paid their part.
        $equal = array_fill_keys($members, 0);
        $lines = [];
        foreach ($in['equal_lines'] ?? [] as $line) {
            $amount = self::cents($line['amount']);
            if ($amount < 0) {
                throw new InvalidArgumentException('An equal-parts line cannot be negative.');
            }
            // A line planned for one member is theirs alone; a shared line is split in equal parts.
            $owner = isset($line['member']) ? (string) $line['member'] : null;
            if ($owner !== null && ! in_array($owner, $members, true)) {
                throw new InvalidArgumentException("Unknown member {$owner} in an equal-parts line.");
            }
            if ($owner !== null) {
                $shares = array_fill_keys($members, 0);
                $shares[$owner] = $amount;
            } else {
                $shares = self::distribute($amount, array_fill_keys($members, 1));
            }
            foreach ($shares as $k => $s) {
                $equal[$k] += $s;
            }
            $lines[] = ['key' => (string) $line['key'], 'label' => (string) $line['label'], 'amount' => self::str($amount), 'shares' => array_map([self::class, 'str'], $shares)];
        }

        $position = $credit = [];
        foreach ($members as $k) {
            $position[$k] = $paid[$k] + $equal[$k] - $due[$k];
            $credit[$k] = $owedBefore[$k] + $position[$k];
        }
        $cash = $cashBefore - $withdrawals;

        // Strict mode: the month's overspending is attributed to whoever spent beyond their contribution.
        $catchUpNext = array_fill_keys($members, 0);
        $overspent = array_sum($position);
        if ($strict && $overspent > 0) {
            $catchUpNext = self::distribute($overspent, array_map(fn (int $p) => max(0, $p), $position)) + $catchUpNext;
        }

        $available = $cash;
        $owed = 0;
        foreach ($members as $k) {
            if ($credit[$k] < 0) {
                $available -= $credit[$k];
            } else {
                $owed += $credit[$k];
            }
        }

        $repaid = array_fill_keys($members, 0);
        if ($available >= $owed) {
            foreach ($members as $k) {
                $repaid[$k] = max(0, $credit[$k]);
            }
            $cashAfter = $available - $owed;
        } else {
            $creditors = array_filter($credit, fn (int $c) => $c > 0);
            $repaid = self::distribute($available, $creditors) + $repaid;
            $cashAfter = 0;
        }
        $owedAfter = [];
        foreach ($members as $k) {
            $owedAfter[$k] = max(0, $credit[$k]) - $repaid[$k];
        }

        // What is handed out of the surplus at closing (members, goals).
        $parties = array_merge($members, [self::JOINT]);
        $allocations = [];
        $handedOut = 0;
        foreach ($in['allocations'] ?? [] as $a) {
            $to = (string) $a['to'];
            $amount = self::cents($a['amount']);
            if ($amount <= 0 || ! (in_array($to, $members, true) || str_starts_with($to, 'goal:'))) {
                throw new InvalidArgumentException('An allocation goes to a member or a goal, for a positive amount.');
            }
            $handedOut += $amount;
            $allocations[] = ['to' => $to, 'label' => (string) ($a['label'] ?? ''), 'amount' => self::str($amount)];
            if (! in_array($to, $parties, true)) {
                $parties[] = $to;
            }
        }
        if ($handedOut > $cashAfter) {
            throw new InvalidArgumentException('The surplus handed out exceeds what the cash box holds.');
        }
        $kept = $cashAfter - $handedOut;

        // Who hands money to whom: holders give what they hold, the previous
        // keeper gives the cash box; creditors receive what is paid back, the
        // keeper receives what stays in the cash box.
        $keeperParty = $keeper ?? self::JOINT;
        $previousParty = $previousKeeper ?? self::JOINT;
        $net = array_fill_keys($parties, 0);
        foreach ($members as $k) {
            $net[$k] += $repaid[$k] - max(0, -$credit[$k]);
        }
        foreach ($allocations as $a) {
            $net[$a['to']] += self::cents($a['amount']);
        }
        $net[$previousParty] -= $cash;
        $net[$keeperParty] += $kept;
        if (array_sum($net) !== 0) {
            throw new LogicException('Settlement transfers do not balance.');
        }
        $transfers = self::transfers($net, $parties);

        // Conservation: the family's net worth only moves by what happened this month.
        $before = $cashBefore - array_sum($owedBefore);
        $after = $kept - array_sum($owedAfter);
        $monthResult = -array_sum($position) - $withdrawals - $handedOut;
        if ($after !== $before + $monthResult || $kept < 0 || min($owedAfter) < 0 || ($kept > 0 && array_sum($owedAfter) > 0)) {
            throw new LogicException('Settlement totals do not reconcile.');
        }

        $out = [];
        foreach ($members as $k) {
            $out[$k] = [
                'due' => self::str($due[$k]),
                'catch_up' => self::str($catchUp[$k]),
                'paid' => self::str($paid[$k]),
                'equal' => self::str($equal[$k]),
                'position' => self::str($position[$k]),
                'owed_before' => self::str($owedBefore[$k]),
                'credit' => self::str($credit[$k]),
                'repaid' => self::str($repaid[$k]),
                'owed_after' => self::str($owedAfter[$k]),
                'catch_up_next' => self::str($catchUpNext[$k]),
            ];
        }

        return [
            'members' => $out,
            'equal_lines' => $lines,
            'totals' => [
                'due' => self::str(array_sum($due)),
                'paid' => self::str(array_sum($paid)),
                'equal' => self::str(array_sum($equal)),
                'spent' => self::str(array_sum($paid) + array_sum($equal)),
                // Positive: surplus of the month (contributions not spent); negative: overspending.
                'result' => self::str(-array_sum($position)),
            ],
            'cash_before' => self::str($cashBefore),
            'withdrawals' => self::str($withdrawals),
            'surplus' => self::str($cashAfter),
            'allocations' => $allocations,
            'cash_after' => self::str($kept),
            'deficit_after' => self::str(array_sum($owedAfter)),
            'keeper' => $keeper,
            'previous_keeper' => $previousKeeper,
            'strict' => $strict,
            'transfers' => $transfers,
        ];
    }

    /**
     * Shares of a withdrawal from the cash box, by percentage (50/50,
     * 70/30...). The percentages must total exactly 100.
     *
     * @param  array<string, string>  $percents
     * @return array<string, string>
     */
    public static function withdrawalShares(string $amount, array $percents): array
    {
        $total = BigDecimal::zero();
        $weights = [];
        foreach ($percents as $k => $p) {
            $p = BigDecimal::of($p === '' ? '0' : $p);
            if ($p->isNegative() || $p->getScale() > 2) {
                throw new InvalidArgumentException('Percentages are positive, two decimals at most.');
            }
            $total = $total->plus($p);
            $weights[(string) $k] = (int) (string) $p->toScale(2)->getUnscaledValue();
        }
        if (! $total->isEqualTo(100)) {
            throw new InvalidArgumentException('Percentages must total 100.');
        }
        $cents = self::cents($amount);
        if ($cents <= 0) {
            throw new InvalidArgumentException('A withdrawal must be positive.');
        }

        return array_map([self::class, 'str'], self::distribute($cents, $weights));
    }

    /** Exact cents of a decimal amount; more than two decimals is refused, never rounded. */
    public static function cents(string|int $amount): int
    {
        try {
            $d = BigDecimal::of(is_int($amount) ? (string) $amount : trim($amount))->toScale(2);
        } catch (MathException) {
            throw new InvalidArgumentException("Not an amount with two decimals at most: {$amount}");
        }

        return $d->getUnscaledValue()->toInt();
    }

    public static function str(int $cents): string
    {
        return (string) BigDecimal::ofUnscaledValue($cents, 2);
    }

    /**
     * Splits cents in proportion of weights (largest remainder: the leftover
     * cents go to the largest fractions, then to the first members). Always
     * totals exactly $total. All weights zero: equal parts.
     *
     * @param  array<string, int>  $weights
     * @return array<string, int>
     */
    public static function distribute(int $total, array $weights): array
    {
        if ($weights === []) {
            if ($total !== 0) {
                throw new LogicException('Nobody to share an amount with.');
            }

            return [];
        }
        foreach ($weights as $w) {
            if ($w < 0) {
                throw new InvalidArgumentException('Weights cannot be negative.');
            }
        }
        if (array_sum($weights) === 0) {
            $weights = array_map(fn () => 1, $weights);
        }
        $sum = BigInteger::of(array_sum($weights));
        $out = $rest = [];
        $given = 0;
        foreach ($weights as $k => $w) {
            $product = BigInteger::of($total)->multipliedBy($w);
            $q = $product->quotient($sum);
            $out[(string) $k] = $q->toInt();
            $rest[(string) $k] = $product->remainder($sum);
            $given += $out[(string) $k];
        }
        $order = array_keys($out);
        $rank = array_flip($order);
        $left = $total - $given;
        usort($order, fn ($a, $b) => $rest[$b]->compareTo($rest[$a]) ?: $rank[$a] <=> $rank[$b]);
        for ($i = 0; $i < $left; $i++) {
            $out[$order[$i % count($order)]]++;
        }

        return $out;
    }

    /**
     * Fewest simple transfers: the one who gives the most pays the one who
     * receives the most, and so on. Ties follow the parties' order.
     *
     * @param  array<string, int>  $net  positive: receives
     * @param  list<string>  $order
     * @return list<array{from: string, to: string, amount: string}>
     */
    private static function transfers(array $net, array $order): array
    {
        $rank = array_flip($order);
        $out = [];
        while (true) {
            $receivers = array_filter($net, fn (int $v) => $v > 0);
            $givers = array_filter($net, fn (int $v) => $v < 0);
            if ($receivers === [] || $givers === []) {
                break;
            }
            uksort($receivers, fn ($a, $b) => [$receivers[$b], $rank[$a]] <=> [$receivers[$a], $rank[$b]]);
            uksort($givers, fn ($a, $b) => [$givers[$a], $rank[$a]] <=> [$givers[$b], $rank[$b]]);
            $to = (string) array_key_first($receivers);
            $from = (string) array_key_first($givers);
            $amount = min($receivers[$to], -$givers[$from]);
            $out[] = ['from' => $from, 'to' => $to, 'amount' => self::str($amount)];
            $net[$to] -= $amount;
            $net[$from] += $amount;
        }

        return $out;
    }
}
