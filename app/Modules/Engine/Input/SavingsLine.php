<?php

namespace App\Modules\Engine\Input;

/**
 * Planned savings allocation and actual net contribution (contributions
 * minus withdrawals, initial amounts excluded) of one goal in one month.
 */
final class SavingsLine
{
    public function __construct(
        public readonly string $key,
        public readonly string $planned = '0',
        public readonly string $actual = '0',
        public readonly string $label = '',
        public readonly string $withdrawn = '0', // taken back this month (already deducted from $actual)
    ) {}
}
