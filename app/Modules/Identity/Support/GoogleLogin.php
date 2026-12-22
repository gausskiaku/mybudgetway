<?php

namespace App\Modules\Identity\Support;

use Laravel\Socialite\Facades\Socialite;

/**
 * "Continue with Google" is offered only once the Google keys are in .env
 * (GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET). Without them nothing shows.
 */
final class GoogleLogin
{
    public static function enabled(): bool
    {
        // The library can be missing for a while when the server could not update vendor/:
        // no button then, rather than a button that leads to an error page.
        return class_exists(Socialite::class)
            && filled(config('services.google.client_id')) && filled(config('services.google.client_secret'));
    }
}
