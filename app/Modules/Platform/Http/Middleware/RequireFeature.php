<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Settings;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks routes of a feature switched off by the platform admin.
 * Usage: ->middleware('feature:whatif')
 */
class RequireFeature
{
    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(app(Settings::class)->feature($feature), 404);

        return $next($request);
    }
}
