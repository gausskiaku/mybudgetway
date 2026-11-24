<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Registration open, closed, or by invitation only (a pending invitation
 * link must have been opened in this browser).
 */
class RegistrationGate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (trim($request->path(), '/') !== 'register') {
            return $next($request);
        }

        $mode = app(Settings::class)->get('access.registration');
        if ($mode === 'open' || ($mode === 'invite' && $request->session()->has('invitation_token'))) {
            return $next($request);
        }

        return response()->view('auth.registration-closed', ['mode' => $mode], 403);
    }
}
