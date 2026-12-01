<?php

namespace App\Modules\Engine\Result;

/**
 * All figures of one month. Amounts are exact decimal strings ("-1000.00").
 *
 *  PC = planned cumulative balance, AC = actual, FC = projected ("where will I land").
 */
final class MonthResult
{
    /**
     * @param  array<string, CategoryResult>  $categories
     */
    public function __construct(
        public readonly string $month,              // Y-m
        public readonly string $period,             // past | current | future
        public readonly bool $closed,
        public readonly string $plannedIncome,      // PI
        public readonly string $plannedExpenses,    // PE
        public readonly string $plannedSavings,     // PS
        public readonly string $actualIncome,       // AI
        public readonly string $actualExpenses,     // AE
        public readonly string $actualSavings,      // AS
        public readonly string $adjustments,        // ADJ
        public readonly string $stillExpectedIncome,
        public readonly string $plannedResult,      // PI − PE − PS − PROV + REL + ADJ + PDEBT
        public readonly string $actualResult,       // AI − AE − AS + ADJ + DEBT + PAID
        public readonly string $projectedResult,    // FC − FC(previous)
        public readonly string $plannedOpening,
        public readonly string $plannedClosing,     // PC
        public readonly string $actualOpening,
        public readonly string $actualClosing,      // AC
        public readonly string $projectedOpening,
        public readonly string $projectedClosing,   // FC
        public readonly array $categories,
        /** @var array<string, array{key: string, label: string, planned: string, actual: string, status: string, expected_date: ?string}> */
        public readonly array $incomeLines = [],
        /** @var array<string, array{key: string, label: string, planned: string, actual: string}> */
        public readonly array $savingsLines = [],
        public readonly string $plannedProvisions = '0.00',  // PROV: set aside for yearly bills
        public readonly string $provisionRelease = '0.00',   // REL: reserve released in the due month
        /** @var array<string, array{key: string, label: string, target: string, set_aside: string, reserve: string, release: string, due: string, months_left: int}> */
        public readonly array $provisionLines = [],
        public readonly string $debtFlows = '0.00',          // DEBT: borrowed/lent/repaid (signed)
        public readonly string $debtDue = '0.00',            // still to repay on debts due this month (projection only)
        public readonly string $plannedDebtFlows = '0.00',   // PDEBT: debt flows of the plan (scheduled repayments included)
        public readonly string $scheduledDebt = '0.00',      // planned recurring debt repayments (signed)
        public readonly string $memberPaid = '0.00',         // PAID: shared spending paid personally by members (actual only)
        public readonly string $circlePlanned = '0.00',      // savings circles, planned (signed)
        public readonly string $circleActual = '0.00',       // savings circles, confirmed (signed)
        public readonly string $circleReserve = '0.00',      // savings circles, pot kept for the payments left (signed)
    ) {}

    public function isPast(): bool
    {
        return $this->period === 'past';
    }

    public function isCurrent(): bool
    {
        return $this->period === 'current';
    }

    public function isFuture(): bool
    {
        return $this->period === 'future';
    }

    /**
     * Balance shown as "the" balance of the month: actual for past months,
     * projected for the current and future months.
     */
    public function headlineClosing(): string
    {
        return $this->isPast() ? $this->actualClosing : $this->projectedClosing;
    }
}
