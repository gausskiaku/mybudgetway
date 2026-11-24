<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\BrandAssets;
use App\Modules\Platform\Models\Announcement;
use App\Modules\Platform\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public platform endpoints: brand images, maintenance bypass link,
 * dismissing an announcement.
 */
class PlatformController extends Controller
{
    public function asset(BrandAssets $assets, string $name): Response
    {
        return $assets->response($name);
    }

    public function bypass(Request $request, Settings $settings, string $secret): RedirectResponse
    {
        $expected = (string) $settings->get('maintenance.secret');
        abort_unless($expected !== '' && hash_equals($expected, $secret), 404);
        $request->session()->put('maintenance_bypass', true);

        return redirect()->route('home');
    }

    public function dismiss(Request $request, Announcement $announcement): RedirectResponse
    {
        abort_unless($announcement->dismissible, 403);
        $announcement->dismissFor($request->user());

        return back();
    }
}
