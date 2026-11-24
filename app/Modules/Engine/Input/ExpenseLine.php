<?php

namespace App\Modules\Engine\Input;

/**
 * Planned and actual spending of one category in one month.
 * Threshold overrides (percent) are optional; the workspace defaults apply otherwise.
 */
final class ExpenseLine
{
    public function __construct(
        public readonly string $key,
        public readonly string $planned = '0',
        public readonly string $actual = '0',
        public readonly string $label = '',
        public readonly ?int $warnPct = null,
        public readonly ?int $exceedPct = null,
    ) {}
}
