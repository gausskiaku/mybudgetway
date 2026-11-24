<?php

namespace App\Modules\Admin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() || ! Gate::forUser($request->user())->allows('platform-admin')) {
            abort(404);
        }

        // "Two-step verification required for admins" (platform setting).
        if (settings('access.admin_2fa') && ! $request->user()->two_factor_confirmed_at) {
            return redirect()->route('settings')->withErrors(['two_factor' => __('admin_settings.errors.admin_needs_2fa')]);
        }

        return $next($request);
    }
}
