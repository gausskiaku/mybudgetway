<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Settings;
use Closure;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Symfony\Component\HttpFoundation\Response;

/**
 * Laravel's "verified" middleware, unless the admin turned email
 * verification off (not recommended; on by default).
 */
class EnsureEmailIsVerifiedIfRequired extends EnsureEmailIsVerified
{
    public function handle($request, Closure $next, $redirectToRoute = null): Response
    {
        if (! app(Settings::class)->get('access.require_verification')) {
            return $next($request);
        }

        return parent::handle($request, $next, $redirectToRoute);
    }
}
