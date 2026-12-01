<?php

namespace App\Modules\Engine\Result;

use App\Modules\Engine\CategoryStatus;
use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use Brick\Money\Money;
use OutOfRangeException;

/**
 * Output of the engine: one MonthResult per month of the range, plus
 * aggregation helpers (annual summaries, lowest point, first deficit).
 */
final class EngineResult
{
    /**
     * @param  array<string, MonthResult>  $months  ordered, keyed by Y-m
     */
    public function __construct(
        public readonly string $currency,
        public readonly string $openingBalance,
        public readonly string $currentMonth,
        public readonly array $months,
        public readonly int $warnPct,
        public readonly int $exceedPct,
    ) {}

    public function month(string $ym): MonthResult
    {
        if (! isset($this->months[$ym])) {
            throw new OutOfRangeException("Month {$ym} is outside the computed range.");
        }

        return $this->months[$ym];
    }

    public function has(string $ym): bool
    {
        return isset($this->months[$ym]);
    }

    public function first(): MonthResult
    {
        return $this->months[array_key_first($this->months)];
    }

    public function last(): MonthResult
    {
        return $this->months[array_key_last($this->months)];
    }

    /**
     * @return list<MonthResult>
     */
    public function range(string $from, string $to): array
    {
        return array_values(array_filter($this->months, fn (MonthResult $m) => $m->month >= $from && $m->month <= $to));
    }

    /**
     * Totals over a range of months (annual summary = a 12-month slice).
     *
     * @return array<string, string>
     */
    public function totals(string $from, string $to): array
    {
        $keys = ['plannedIncome', 'plannedExpenses', 'plannedSavings', 'actualIncome', 'actualExpenses', 'actualSavings', 'adjustments', 'debtFlows', 'plannedDebtFlows', 'scheduledDebt', 'memberPaid', 'circlePlanned', 'circleActual', 'plannedResult', 'actualResult', 'projectedResult'];
        $sum = array_fill_keys($keys, M::zero($this->currency));
        $rows = $this->range($from, $to);

        foreach ($rows as $row) {
            foreach ($keys as $k) {
                $sum[$k] = $sum[$k]->plus(M::of($row->{$k}, $this->currency));
            }
        }

        $out = array_map(fn (Money $m) => M::str($m), $sum);
        $first = $rows[0] ?? null;
        $last = $rows ? $rows[count($rows) - 1] : null;
        $out['plannedOpening'] = $first?->plannedOpening ?? '0.00';
        $out['actualOpening'] = $first?->actualOpening ?? '0.00';
        $out['projectedOpening'] = $first?->projectedOpening ?? '0.00';
        $out['plannedClosing'] = $last?->plannedClosing ?? '0.00';
        $out['actualClosing'] = $last?->actualClosing ?? '0.00';
        $out['projectedClosing'] = $last?->projectedClosing ?? '0.00';

        return $out;
    }

    /**
     * Per-category totals over a range with the status computed on the
     * totals (year-to-date status uses YTD plan vs YTD actual).
     *
     * @return array<string, CategoryResult>
     */
    public function categoryTotals(string $from, string $to): array
    {
        $planned = [];
        $actual = [];
        $labels = [];
        foreach ($this->range($from, $to) as $row) {
            foreach ($row->categories as $key => $c) {
                $planned[$key] = ($planned[$key] ?? M::zero($this->currency))->plus(M::of($c->planned, $this->currency));
                $actual[$key] = ($actual[$key] ?? M::zero($this->currency))->plus(M::of($c->actual, $this->currency));
                $labels[$key] = $c->label;
            }
        }

        $out = [];
        foreach ($planned as $key => $p) {
            $a = $actual[$key];
            $out[$key] = new CategoryResult(
                key: (string) $key,
                label: $labels[$key],
                planned: M::str($p),
                actual: M::str($a),
                remaining: M::str($p->minus($a)),
                usedPct: M::percent($a, $p),
                status: CategoryStatus::evaluate($p, $a, $this->warnPct, $this->exceedPct),
                projected: M::str(M::max($p, $a)),
            );
        }

        return $out;
    }

    /**
     * Lowest projected closing balance from $from (inclusive) to the end.
     *
     * @return array{month: string, amount: string}|null
     */
    public function lowestProjected(?string $from = null): ?array
    {
        $low = null;
        foreach ($this->months as $ym => $row) {
            if ($from !== null && $ym < $from) {
                continue;
            }
            if ($low === null || M::of($row->projectedClosing, $this->currency)->isLessThan(M::of($low['amount'], $this->currency))) {
                $low = ['month' => $ym, 'amount' => $row->projectedClosing];
            }
        }

        return $low;
    }

    /**
     * First month (from $from, within $within months) whose projected
     * closing balance is negative.
     */
    public function firstProjectedDeficit(?string $from = null, int $within = 12): ?string
    {
        $from ??= $this->currentMonth;
        $limit = Months::add($from, $within - 1);

        foreach ($this->months as $ym => $row) {
            if ($ym < $from || $ym > $limit) {
                continue;
            }
            if (M::of($row->projectedClosing, $this->currency)->isNegative()) {
                return $ym;
            }
        }

        return null;
    }
}
