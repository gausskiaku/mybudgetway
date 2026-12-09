<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * One named limiter per action. The generic "throttle:5,1" form keys the
 * counter by user only, so unrelated actions (opening invitations,
 * accepting, deleting the account) used to share one counter.
 */
class RateLimitServiceProvider extends ServiceProvider
{
    /** name => [max attempts, decay minutes] */
    public const LIMITS = [
        'maintenance-bypass' => [10, 1],
        'invitation-view' => [30, 1],
        'invitation-accept' => [10, 1],
        'account-export' => [5, 1],
        'account-delete' => [5, 1],
        'admin-user-mail' => [6, 1],
        'admin-user-reset' => [6, 1],
        'admin-upload' => [20, 1],
        'admin-mail-test' => [5, 1],
        'admin-backup' => [6, 10],
        'admin-rates' => [6, 10],
        'goal-image' => [20, 1],
        'report-export' => [30, 1],
        'transactions-store' => [120, 1],
        'merchant-suggest' => [120, 1],
        'offline-snapshot' => [30, 1],
        'offline-sync' => [120, 1],
        'import' => [10, 1],
        'contact' => [10, 60],
        'installer' => [20, 10],
    ];

    public function boot(): void
    {
        foreach (self::LIMITS as $name => [$max, $minutes]) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinutes($minutes, $max)
                ->by($name.'|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
        }
    }
}
