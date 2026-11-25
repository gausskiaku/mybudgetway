<?php

namespace App\Modules\Engine\Input;

/**
 * One planned income occurrence (e.g. a paycheck) in a month.
 *
 * $actual is the amount actually received against this line (0 when none).
 * $status: expected | received | cancelled.
 */
final class IncomeLine
{
    public const EXPECTED = 'expected';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    public function __construct(
        public readonly string $key,
        public readonly string $planned,
        public readonly string $status = self::EXPECTED,
        public readonly string $actual = '0',
        public readonly ?string $expectedDate = null, // Y-m-d
        public readonly string $label = '',
    ) {}
}
