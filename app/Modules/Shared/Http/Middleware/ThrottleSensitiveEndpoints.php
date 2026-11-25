<?php

namespace App\Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rate limits for Fortify endpoints that ship without a limiter
 * (registration, password reset). Login, two-factor and verification
 * use Fortify's own named limiters.
 */
class ThrottleSensitiveEndpoints
{
    /** route name => [max attempts, decay seconds] */
    private const LIMITS = [
        // Per IP (a family signs up from one network): admin setting, default 20/hour.
        'register.store' => [20, 3600],
        'password.email' => [5, 600],
        'password.update' => [5, 600],
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST')) {
            return $next($request);
        }

        $name = $this->routeName($request);
        if ($name === null || ! isset(self::LIMITS[$name])) {
            return $next($request);
        }

        [$max, $decay] = self::LIMITS[$name];
        $email = Str::lower((string) $request->input('email'));
        $keys = [];
        if ($name === 'register.store') {
            $keys['sensitive:'.$name.':'.$request->ip()] = max(1, (int) settings('access.registrations_per_hour'));
            $keys['sensitive:'.$name.':email:'.sha1($email)] = 3; // the same address, again and again
        } else {
            $keys['sensitive:'.$name.':'.$request->ip().':'.$email] = $max;
        }

        foreach ($keys as $key => $limit) {
            if (RateLimiter::tooManyAttempts($key, $limit)) {
                $seconds = RateLimiter::availableIn($key);

                return back()->withInput($request->except(['password', 'password_confirmation']))
                    ->withErrors(['email' => __('auth.throttle', ['seconds' => $seconds, 'minutes' => (int) ceil($seconds / 60)])])
                    ->setStatusCode(429);
            }
        }
        foreach (array_keys($keys) as $key) {
            RateLimiter::hit($key, $decay);
        }

        return $next($request);
    }

    private function routeName(Request $request): ?string
    {
        $path = '/'.ltrim($request->path(), '/');

        return match ($path) {
            '/register' => 'register.store',
            '/forgot-password' => 'password.email',
            '/reset-password' => 'password.update',
            default => null,
        };
    }
}
