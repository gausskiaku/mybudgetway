<?php

namespace App\Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locale resolution: user setting, then ?lang= in the address (each
 * language of a public page has its own URL for search engines), then
 * session choice (guest switch), then the browser's Accept-Language,
 * then the app default.
 * The resolved locale is persisted in the session.
 */
class SetLocale
{
    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = self::resolve($request);
        App::setLocale($locale);

        // The browser's time zone (set by a small script) becomes the user's
        // default time zone for dates shown in their activity log.
        $tz = $request->cookies->get('tz');
        if (($user = $request->user()) && ! $user->timezone && is_string($tz) && in_array($tz, timezone_identifiers_list(), true)) {
            $user->forceFill(['timezone' => $tz])->saveQuietly();
        }

        $response = $next($request);

        // Remember the language for a year, so it survives logging out.
        if ($request->cookies->get(self::COOKIE) !== $locale && method_exists($response, 'withCookie')) {
            $response->headers->setCookie(cookie()->forever(self::COOKIE, $locale));
        }

        return $response;
    }

    public static function resolve(Request $request): string
    {
        $available = config('app.available_locales', ['fr', 'en']);

        $user = $request->user();
        if ($user && in_array($user->locale, $available, true)) {
            $request->session()->put('locale', $user->locale);

            return $user->locale;
        }

        $query = $request->query('lang');
        if (is_string($query) && in_array($query, $available, true)) {
            if ($request->hasSession()) {
                $request->session()->put('locale', $query);
            }

            return $query;
        }

        $session = $request->hasSession() ? $request->session()->get('locale') : null;
        if (in_array($session, $available, true)) {
            return $session;
        }

        $cookie = $request->cookies->get(self::COOKIE);
        if (in_array($cookie, $available, true)) {
            if ($request->hasSession()) {
                $request->session()->put('locale', $cookie);
            }

            return $cookie;
        }

        $preferred = $request->getPreferredLanguage($available);
        $locale = in_array($preferred, $available, true) ? $preferred : config('app.locale');

        if ($request->hasSession()) {
            $request->session()->put('locale', $locale);
        }

        return $locale;
    }
}
