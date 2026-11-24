<?php

namespace App\Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

/**
 * Locale resolution: user setting, then session choice (guest switch),
 * then the browser's Accept-Language, then the app default.
 * The resolved locale is persisted in the session.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale(self::resolve($request));

        return $next($request);
    }

    public static function resolve(Request $request): string
    {
        $available = config('app.available_locales', ['fr', 'en']);

        $user = $request->user();
        if ($user && in_array($user->locale, $available, true)) {
            $request->session()->put('locale', $user->locale);

            return $user->locale;
        }

        $session = $request->hasSession() ? $request->session()->get('locale') : null;
        if (in_array($session, $available, true)) {
            return $session;
        }

        $preferred = $request->getPreferredLanguage($available);
        $locale = in_array($preferred, $available, true) ? $preferred : config('app.locale');

        if ($request->hasSession()) {
            $request->session()->put('locale', $locale);
        }

        return $locale;
    }
}
