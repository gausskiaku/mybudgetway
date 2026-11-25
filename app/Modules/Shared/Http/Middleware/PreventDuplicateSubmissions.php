<?php

namespace App\Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotency guard for every form: each form carries a one-time token
 * (`_idem`, added by app.js). A second submission of the same token within
 * ten minutes (double tap, slow network, back + resubmit) does nothing and
 * returns to the page with a short message.
 */
class PreventDuplicateSubmissions
{
    public const FIELD = '_idem';

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->input(self::FIELD);
        if (! $request->isMethod('POST') || ! is_string($token) || ! preg_match('/^[A-Za-z0-9-]{16,64}$/', $token)) {
            return $next($request);
        }

        $owner = $request->user()?->getAuthIdentifier() ?? ($request->hasSession() ? $request->session()->getId() : $request->ip());
        $key = 'idem:'.sha1($owner.'|'.$token);

        if (! Cache::add($key, 1, now()->addMinutes(10))) {
            return redirect()->back(303)->with('toast', __('common.already_saved'));
        }

        return $next($request);
    }
}
