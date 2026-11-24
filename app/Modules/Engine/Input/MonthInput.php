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
     */
    public function __construct(
        public readonly array $incomeLines = [],
        public readonly array $expenseLines = [],
        public readonly array $savingsLines = [],
        public readonly string $otherIncome = '0',
        public readonly string $adjustments = '0',
        public readonly bool $closed = false,
    ) {}

    public static function empty(): self
    {
        return new self;
    }
}
