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
        'register.store' => [5, 3600],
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
        $key = 'sensitive:'.$name.':'.$request->ip();
        if ($name !== 'register.store') {
            $key .= ':'.Str::lower((string) $request->input('email'));
        }

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $seconds = RateLimiter::availableIn($key);

            return back()->withInput($request->except(['password', 'password_confirmation']))
                ->withErrors(['email' => __('auth.throttle', ['seconds' => $seconds])])
                ->setStatusCode(429);
        }

        RateLimiter::hit($key, $decay);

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
