<?php

namespace App\Modules\Shared\Audit;

/**
 * Keyed hash for IPs and user agents: lets us correlate events without
 * storing the raw values.
 */
class Hasher
{
    public static function hash(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
