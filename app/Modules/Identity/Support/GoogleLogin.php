<?php

namespace App\Modules\Identity\Support;

/**
 * "Continue with Google" is offered only once the Google keys are in .env
 * (GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET). Without them nothing shows.
 */
final class GoogleLogin
{
    public static function enabled(): bool
    {
        return filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }
}
