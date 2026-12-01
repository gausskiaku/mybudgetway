<?php

namespace App\Modules\Engine\Input;

/**
 * Everything the engine needs to know about one month.
 */
final class MonthInput
{
    /**
     * @param  list<IncomeLine>  $incomeLines
     * @param  array<string, ExpenseLine>  $expenseLines  keyed by category key
     * @param  array<string, SavingsLine>  $savingsLines  keyed by goal key
     * @param  string  $otherIncome  income received without a planned line
     * @param  string  $adjustments  balance adjustments (signed)
     * @param  bool  $closed  a closed month projects with actual figures only
     * @param  string  $debtFlows  money borrowed, lent or repaid (signed; neither income nor spending)
     * @param  string  $debtDue  what is still to repay on debts due this month (signed, projected balance only)
     * @param  string  $debtPlanned  scheduled debt repayments of the month (signed): the planned chain uses them
     * @param  string  $debtScheduledActual  the part of $debtFlows that confirms a scheduled repayment (signed)
     * @param  string  $memberPaid  shared-space spending paid personally by members: the space's account did not pay it (actual only)
     * @param  string  $circlePlanned  savings circles: turns of the month (signed; neither income nor spending)
     * @param  string  $circleActual  savings circles: turns confirmed this month (signed)
     * @param  string  $circleDue  savings circles: what the projection still expects (signed)
     * @param  string  $circleReserve  savings circles: part of the pot to keep for the payments left (negative in the month of the pot, given back with each payment; "left to assign" only)
     */
    public function __construct(
        public readonly array $incomeLines = [],
        public readonly array $expenseLines = [],
        public readonly array $savingsLines = [],
        public readonly string $otherIncome = '0',
        public readonly string $adjustments = '0',
        public readonly bool $closed = false,
        public readonly string $debtFlows = '0',
        public readonly string $debtDue = '0',
        public readonly string $debtPlanned = '0',
        public readonly string $debtScheduledActual = '0',
        public readonly string $memberPaid = '0',
        public readonly string $circlePlanned = '0',
        public readonly string $circleActual = '0',
        public readonly string $circleDue = '0',
        public readonly string $circleReserve = '0',
    ) {}

    public static function empty(): self
    {
        return new self;
    }
}
