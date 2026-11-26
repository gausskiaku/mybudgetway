<?php

namespace App\Modules\Engine;

use App\Modules\Engine\Support\M;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;

/**
 * Debt arithmetic: interest, amortization (end date, total interest) and the
 * avalanche / snowball repayment strategies. Exact decimals, every interest
 * amount rounded half up to the cent.
 *
 * Conventions (written on screen too):
 *  - a repayment schedule earns interest per period: annual rate ÷ number of
 *    periods per year (÷ 12 for a monthly payment);
 *  - a repayment typed by hand earns interest per day since the previous
 *    repayment: annual rate × days ÷ 365.
 */
final class DebtMath
{
    public const MAX_PERIODS = 600; // 50 years of monthly payments

    public const PERIODS = ['weekly' => 52, 'biweekly' => 26, 'monthly' => 12, 'quarterly' => 4, 'yearly' => 1];

    public static function periodsPerYear(string $frequency): int
    {
        return self::PERIODS[$frequency] ?? 12;
    }

    /**
     * Interest of one period: principal × rate % ÷ periods per year.
     */
    public static function periodInterest(Money $principal, ?string $annualRate, int $periodsPerYear): Money
    {
        if ($annualRate === null || BigDecimal::of($annualRate)->isZero() || ! $principal->isPositive()) {
            return M::zero($principal->getCurrency()->getCurrencyCode());
        }
        $amount = $principal->getAmount()->multipliedBy($annualRate)
            ->dividedBy(BigDecimal::of(100)->multipliedBy($periodsPerYear), 2, RoundingMode::HALF_UP);

        return M::of($amount, $principal->getCurrency()->getCurrencyCode());
    }

    /**
     * Interest over a number of days: principal × rate % × days ÷ 365.
     */
    public static function dailyInterest(string $principal, ?string $annualRate, int $days, string $currency): string
    {
        if ($annualRate === null || $days <= 0 || BigDecimal::of($annualRate)->isZero() || BigDecimal::of($principal)->isLessThanOrEqualTo(0)) {
            return M::str(M::zero($currency));
        }

        return M::str(M::of(BigDecimal::of($principal)->multipliedBy($annualRate)->multipliedBy($days)
            ->dividedBy(36500, 2, RoundingMode::HALF_UP), $currency));
    }

    /**
     * Repays $principal with a fixed $payment every period until nothing is
     * left (the last payment is smaller). When the payment does not even
     * cover the interest, the debt never ends: paid_off is false.
     *
     * @return array{payments: list<array{amount: string, interest: string, principal: string, balance: string}>, periods: int, total_interest: string, total_paid: string, paid_off: bool}
     */
    public static function amortize(string $principal, ?string $annualRate, string $payment, int $periodsPerYear, string $currency, int $maxPeriods = self::MAX_PERIODS): array
    {
        $balance = M::of($principal, $currency);
        $pay = M::of($payment, $currency);
        $interestTotal = M::zero($currency);
        $paidTotal = M::zero($currency);
        $rows = [];
        if (! $pay->isPositive()) {
            return ['payments' => [], 'periods' => 0, 'total_interest' => '0.00', 'total_paid' => '0.00', 'paid_off' => ! $balance->isPositive()];
        }
        while ($balance->isPositive() && count($rows) < $maxPeriods) {
            $interest = self::periodInterest($balance, $annualRate, $periodsPerYear);
            if (! $pay->isGreaterThan($interest)) {
                return ['payments' => $rows, 'periods' => count($rows), 'total_interest' => M::str($interestTotal), 'total_paid' => M::str($paidTotal), 'paid_off' => false];
            }
            $due = $balance->plus($interest);
            $amount = $pay->isGreaterThan($due) ? $due : $pay;
            $balance = $due->minus($amount);
            $interestTotal = $interestTotal->plus($interest);
            $paidTotal = $paidTotal->plus($amount);
            $rows[] = ['amount' => M::str($amount), 'interest' => M::str($interest), 'principal' => M::str($amount->minus($interest)), 'balance' => M::str($balance)];
        }

        return ['payments' => $rows, 'periods' => count($rows), 'total_interest' => M::str($interestTotal), 'total_paid' => M::str($paidTotal), 'paid_off' => ! $balance->isPositive()];
    }

    /**
     * Compares paying the minimums only with the two classic strategies, for a
     * monthly repayment budget (never below the sum of the minimums):
     *  - avalanche: the extra goes to the highest rate first (least interest);
     *  - snowball:  the extra goes to the smallest balance first (quick wins).
     * When a debt is repaid, its payment rolls over to the next one (except
     * in the "minimums only" comparison, where each debt keeps its minimum).
     *
     * @param  list<array{key: string, label: string, balance: string, rate: ?string, minimum: ?string}>  $debts
     * @return array{budget: string, minimums: string, strategies: array<string, array{months: int, total_interest: string, total_paid: string, paid_off: bool, order: list<string>, payoff: array<string, int>}>}
     */
    public static function strategies(array $debts, string $monthlyBudget, string $currency): array
    {
        $minimums = M::zero($currency);
        foreach ($debts as $d) {
            $minimums = $minimums->plus(M::of($d['minimum'] ?? '0', $currency));
        }
        $budget = M::max(M::of($monthlyBudget, $currency), $minimums);

        $avalanche = $debts;
        usort($avalanche, fn ($a, $b) => BigDecimal::of($b['rate'] ?? '0')->compareTo(BigDecimal::of($a['rate'] ?? '0'))
            ?: M::of($a['balance'], $currency)->compareTo(M::of($b['balance'], $currency)));
        $snowball = $debts;
        usort($snowball, fn ($a, $b) => M::of($a['balance'], $currency)->compareTo(M::of($b['balance'], $currency))
            ?: BigDecimal::of($b['rate'] ?? '0')->compareTo(BigDecimal::of($a['rate'] ?? '0')));

        return [
            'budget' => M::str($budget),
            'minimums' => M::str($minimums),
            'strategies' => [
                'minimum' => self::simulate($avalanche, $minimums, $currency, rollover: false),
                'avalanche' => self::simulate($avalanche, $budget, $currency),
                'snowball' => self::simulate($snowball, $budget, $currency),
            ],
        ];
    }

    /**
     * Repayments ÷ income, in % (null without income).
     */
    public static function incomeRatio(string $monthlyRepayments, string $monthlyIncome, string $currency): ?string
    {
        return M::percent(M::of($monthlyRepayments, $currency), M::of($monthlyIncome, $currency));
    }

    /**
     * @param  list<array{key: string, label: string, balance: string, rate: ?string, minimum: ?string}>  $ordered
     * @return array{months: int, total_interest: string, total_paid: string, paid_off: bool, order: list<string>, payoff: array<string, int>}
     */
    private static function simulate(array $ordered, Money $budget, string $currency, bool $rollover = true): array
    {
        $bal = [];
        foreach ($ordered as $d) {
            $bal[$d['key']] = M::of($d['balance'], $currency);
        }
        $interestTotal = M::zero($currency);
        $paidTotal = M::zero($currency);
        $payoff = [];
        $month = 0;
        $open = fn (array $bal) => array_filter($bal, fn (Money $b) => $b->isPositive());

        while ($open($bal) !== [] && $month < self::MAX_PERIODS && $budget->isPositive()) {
            $month++;
            $left = $budget;
            foreach ($ordered as $d) {
                $k = $d['key'];
                if (! $bal[$k]->isPositive()) {
                    continue;
                }
                $interest = self::periodInterest($bal[$k], $d['rate'], 12);
                $bal[$k] = $bal[$k]->plus($interest);
                $interestTotal = $interestTotal->plus($interest);
            }
            // Minimums first, then everything left to the first debt in the order.
            foreach ($ordered as $d) {
                $k = $d['key'];
                if (! $bal[$k]->isPositive()) {
                    continue;
                }
                $min = M::of($d['minimum'] ?? '0', $currency);
                $pay = $min->isGreaterThan($bal[$k]) ? $bal[$k] : $min;
                $pay = $pay->isGreaterThan($left) ? $left : $pay;
                $bal[$k] = $bal[$k]->minus($pay);
                $left = $left->minus($pay);
                $paidTotal = $paidTotal->plus($pay);
            }
            foreach ($ordered as $d) {
                $k = $d['key'];
                if (! $rollover || ! $left->isPositive()) {
                    break;
                }
                if (! $bal[$k]->isPositive()) {
                    continue;
                }
                $pay = $left->isGreaterThan($bal[$k]) ? $bal[$k] : $left;
                $bal[$k] = $bal[$k]->minus($pay);
                $left = $left->minus($pay);
                $paidTotal = $paidTotal->plus($pay);
            }
            foreach ($ordered as $d) {
                if (! isset($payoff[$d['key']]) && ! $bal[$d['key']]->isPositive()) {
                    $payoff[$d['key']] = $month;
                }
            }
        }

        return [
            'months' => $month,
            'total_interest' => M::str($interestTotal),
            'total_paid' => M::str($paidTotal),
            'paid_off' => $open($bal) === [],
            'order' => array_map(fn ($d) => $d['key'], $ordered),
            'payoff' => $payoff,
        ];
    }
}
