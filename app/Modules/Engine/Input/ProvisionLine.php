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
        /** @var array<string, array{0: string, 1: int}> Y-m => [annual amount, due month] from that month on */
        public readonly array $history = [],
    ) {}

    /** The bill as it was planned in a month. */
    public function at(string $ym): self
    {
        $best = null;
        foreach ($this->history as $from => $values) {
            if ($from <= $ym && ($best === null || $from > $best)) {
                $best = $from;
            }
        }

        return $best === null ? $this : new self($this->key, $this->history[$best][0], (int) $this->history[$best][1], $this->label, $this->fromMonth);
    }
}
