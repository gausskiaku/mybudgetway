<?php

namespace App\Modules\Identity\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Honeypot + minimum fill time for the registration form.
 * No third-party captcha service is involved.
 */
class RegistrationGuard
{
    public const HONEYPOT = 'website';

    public const TIMESTAMP = 'form_token';

    public const MIN_SECONDS = 3;

    public static function token(?int $time = null): string
    {
        return Crypt::encryptString((string) ($time ?? time()));
    }

    public static function passes(array $input): bool
    {
        if (! empty($input[self::HONEYPOT] ?? null)) {
            return false;
        }

        try {
            $started = (int) Crypt::decryptString((string) ($input[self::TIMESTAMP] ?? ''));
        } catch (DecryptException) {
            return false;
        }

        $elapsed = time() - $started;

        // Too fast means a bot; older than a day means a replayed token.
        return $elapsed >= self::MIN_SECONDS && $elapsed <= 86400;
    }
}
