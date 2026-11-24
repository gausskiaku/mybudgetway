<?php

namespace App\Modules\Platform;

use Illuminate\Http\Request;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Fortify's login limiter with the number of attempts taken from the
 * platform settings (default 5 per minute per email + IP).
 */
class ThrottledLoginRateLimiter extends LoginRateLimiter
{
    public function tooManyAttempts(Request $request)
    {
        $max = max(3, min(50, (int) app(Settings::class)->get('access.login_attempts')));

        return $this->limiter->tooManyAttempts($this->throttleKey($request), $max);
    }
}
