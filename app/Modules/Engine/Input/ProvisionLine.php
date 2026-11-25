<?php

namespace App\Modules\Engine\Input;

/**
 * A yearly bill provisioned every month ("sinking fund"): annual amount and
 * the month (1–12) when the bill is paid. The cycle is the 12 months that
 * end with the due month; it repeats every year.
 */
final class ProvisionLine
{
    public function __construct(
        public readonly string $key,
        public readonly string $annualTarget,
        public readonly int $dueMonth,
        public readonly string $label = '',
        public readonly ?string $fromMonth = null, // Y-m: provisioned from this month on (never retroactively)
    ) {}
}
