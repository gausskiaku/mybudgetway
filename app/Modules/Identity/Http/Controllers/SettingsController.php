<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Insights\Services\MonthRecapMailer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function show(Request $request): View
    {
        return view('settings.show', ['user' => $request->user()]);
    }

    /**
     * One-tap dark/light switch from the menu.
     */
    public function toggleTheme(Request $request): RedirectResponse
    {
        $user = $request->user();
        $user->forceFill(['theme' => $user->theme === 'light' ? 'dark' : 'light'])->save();

        return back();
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(config('app.available_locales'))],
            'theme' => ['required', Rule::in(['dark', 'light'])],
            'planning_view' => ['required', Rule::in(['monthly', 'annual'])],
            'monthly_recap' => ['nullable', 'boolean'],
            'monthly_recap_pdf' => ['nullable', 'boolean'],
        ]);
        // Unchecked box: nothing is sent. Only stored once the column exists.
        if (MonthRecapMailer::installed()) {
            $data['monthly_recap'] = $request->boolean('monthly_recap');
            $data['monthly_recap_pdf'] = $request->boolean('monthly_recap_pdf', true);
        } else {
            unset($data['monthly_recap'], $data['monthly_recap_pdf']);
        }

        $request->user()->forceFill($data)->save();
        $request->session()->put('locale', $data['locale']);
        app()->setLocale($data['locale']);

        return back()->with('toast', __('common.saved'));
    }
}
