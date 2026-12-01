<?php

namespace App\Modules\Workspaces\Http\Middleware;

use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Shared\Tenancy\RoleCache;
use App\Modules\Workspaces\Models\Workspace;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * First isolation layer: every /w/{workspace}/... route.
 * A non-member gets 404 (the workspace's existence is not revealed).
 */
class EnsureWorkspaceMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $workspace = $request->route('workspace');
        $user = $request->user();

        if (! $workspace instanceof Workspace || ! $user) {
            abort(404);
        }

        $cache = app(RoleCache::class);
        $cache->stop();
        if ($request->isMethod('GET')) {
            $cache->start();
        }
        $role = $user->roleIn($workspace);
        if ($role === null) {
            abort(404);
        }

        app(CurrentWorkspace::class)->set($workspace);
        View::share('currentWorkspace', $workspace);
        View::share('currentRole', $role);

        if ($user->last_workspace_id !== $workspace->id) {
            $user->forceFill(['last_workspace_id' => $workspace->id])->saveQuietly();
        }

        try {
            return $next($request);
        } finally {
            $cache->stop();
        }
    }
}
