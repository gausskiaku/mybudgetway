<?php

namespace App\Modules\Platform\Http\Middleware;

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
        // feature_enabled() also hides a module whose tables are not migrated yet.
        abort_unless(feature_enabled($feature), 404);

        return $next($request);
    }
}
