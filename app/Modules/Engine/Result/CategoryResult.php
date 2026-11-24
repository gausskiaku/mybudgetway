<?php

namespace App\Modules\Engine\Result;

final class CategoryResult
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $planned,
        public readonly string $actual,
        public readonly string $remaining,   // planned − actual (negative = overspent)
        public readonly ?string $usedPct,    // null when planned is 0
        public readonly string $status,      // see CategoryStatus
        public readonly string $projected,   // max(planned, actual) used by the projection
    ) {}
}
