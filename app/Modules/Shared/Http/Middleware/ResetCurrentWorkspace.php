<?php

namespace App\Modules\Shared\Http\Middleware;

use App\Modules\Shared\Tenancy\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every request starts without a current workspace; route-model binding
 * then resolves child records through the workspace in the URL only.
 * (Matters for long-running workers and for tests that reuse the app.)
 */
class ResetCurrentWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        app(CurrentWorkspace::class)->set(null);

        return $next($request);
    }
}
