<?php

namespace App\Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Records that a signed-in account was used: users.last_active_at (written at
 * most every few minutes) and one row per person per day for the admin
 * statistics (active users, retention). No IP, no page, no content.
 */
class TrackActivity
{
    public const EVERY_MINUTES = 5;

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        if ($user && (! $user->last_active_at || $user->last_active_at->lt(now()->subMinutes(self::EVERY_MINUTES)))) {
            try {
                $user->forceFill(['last_active_at' => now()])->saveQuietly();
                DB::table('user_activity_days')->insertOrIgnore(['user_id' => $user->id, 'day' => now()->toDateString()]);
            } catch (\Throwable) {
                // Statistics only: never break a request because of them.
            }
        }

        return $response;
    }
}
