<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Language switch available on guest pages and in the app header.
 */
class LocaleController extends Controller
{
    public function __invoke(Request $request, string $locale): RedirectResponse
    {
        abort_unless(in_array($locale, config('app.available_locales'), true), 404);

        $request->session()->put('locale', $locale);

        if ($user = $request->user()) {
            $user->forceFill(['locale' => $locale])->save();
        }

        // Back to the page, without a ?lang= that would win over the new choice.
        $previous = url()->previous();
        $parts = parse_url($previous);
        if (isset($parts['query'])) {
            parse_str($parts['query'], $query);
            unset($query['lang']);
            $previous = strtok($previous, '?').($query ? '?'.http_build_query($query) : '');
        }

        return redirect()->to($previous);
    }
}
