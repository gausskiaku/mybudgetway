<?php

namespace App\Modules\Platform\Http\Middleware;

use App\Modules\Platform\Settings;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin-controlled maintenance mode. Platform admins keep full access, and
 * anyone holding the secret bypass link too. The landing page stays visible
 * and shows the message; other pages answer 503 with the message.
 */
class MaintenanceMode
{
    private const ALWAYS_ALLOWED = ['login', 'logout', 'two-factor-challenge', 'up', 'manifest.webmanifest', 'offline', 'privacy', 'terms'];

    public static function active(): bool
    {
        $s = app(Settings::class);
        if (! $s->get('maintenance.enabled')) {
            return false;
        }
        $ends = $s->get('maintenance.ends_at');

        return $ends === '' || CarbonImmutable::parse($ends)->isFuture();
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! self::active()) {
            return $next($request);
        }

        $path = trim($request->path(), '/');
        if ($path === '' || in_array($path, self::ALWAYS_ALLOWED, true)
            || $path === config('app.admin_path') || str_starts_with($path, config('app.admin_path').'/') || str_starts_with($path, 'maintenance/')
            || str_starts_with($path, 'locale/') || str_starts_with($path, 'brand/')
            || $request->session()->get('maintenance_bypass') === true
            || $request->user()?->isPlatformAdmin()) {
            return $next($request);
        }

        return response()->view('maintenance', [], 503);
    }
}
