<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Admin\SettingsForm;
use App\Modules\Platform\BrandAssets;
use App\Modules\Platform\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Platform settings, one section per page. Secrets are never sent back
 * to the browser: an empty secret field keeps the stored value.
 */
class SettingsController extends Controller
{
    public function __construct(private Settings $settings) {}

    public function index(): View
    {
        return view('admin.settings.index', ['sections' => SettingsForm::SECTIONS]);
    }

    public function edit(string $section): View
    {
        abort_unless(in_array($section, SettingsForm::SECTIONS, true), 404);

        return view('admin.settings.edit', [
            'section' => $section,
            'fields' => SettingsForm::fields($section),
            'settings' => $this->settings,
        ]);
    }

    public function update(Request $request, string $section): RedirectResponse
    {
        abort_unless(in_array($section, SettingsForm::SECTIONS, true), 404);
        $fields = SettingsForm::fields($section);

        $rules = [];
        foreach ($fields as $f) {
            $name = SettingsForm::field($f['key']);
            $rules[$name] = $f['input'] === 'bool' ? ['nullable', 'boolean'] : $f['rules'];
            if (isset($f['item_rules'])) {
                $rules[$name.'.*'] = $f['item_rules'];
            }
            if ($f['input'] === 'secret') {
                $rules[$name.'_clear'] = ['nullable', 'boolean'];
            }
        }
        $attributes = [];
        foreach ($fields as $f) {
            $attributes[SettingsForm::field($f['key'])] = mb_strtolower(__('admin_settings.fields.'.str_replace('.', '_', $f['key']).'.label'));
        }
        $data = $request->validate($rules, [], $attributes);

        $values = [];
        $revealBypass = null;
        foreach ($fields as $f) {
            $name = SettingsForm::field($f['key']);
            $value = $data[$name] ?? null;
            switch ($f['input']) {
                case 'bool':
                    $values[$f['key']] = $request->boolean($name);
                    break;
                case 'secret':
                    if ($request->boolean($name.'_clear')) {
                        $values[$f['key']] = '';
                    } elseif ($value !== null && $value !== '') {
                        $values[$f['key']] = $value;
                        if ($f['key'] === 'maintenance.secret') {
                            $revealBypass = $value;
                        }
                    }
                    break;
                case 'checkboxes':
                    $selected = array_values((array) ($value ?? []));
                    $values[$f['key']] = ($f['assoc'] ?? false)
                        ? array_combine(array_keys($f['options']), array_map(fn ($k) => in_array($k, $selected, true), array_keys($f['options'])))
                        : $selected;
                    break;
                case 'faq':
                    $values[$f['key']] = SettingsForm::parseFaq($value);
                    break;
                case 'number':
                    $values[$f['key']] = (int) $value;
                    break;
                default:
                    $values[$f['key']] = $value === null ? '' : trim((string) $value);
            }
        }

        $this->guard($section, $values, $request);

        $this->settings->setMany($values, $request->user());

        $redirect = redirect()->route('admin.settings.edit', $section)->with('toast', __('common.saved'));
        if ($revealBypass) {
            // Shown once, right after it was set; never displayed again.
            $redirect->with('bypass_url', route('maintenance.bypass', $revealBypass));
        }

        return $redirect;
    }

    public function upload(Request $request, BrandAssets $assets): RedirectResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'in:logo,icon'],
            'file' => ['required', 'file', 'max:1024', 'mimes:png,svg', 'mimetypes:image/png,image/svg+xml,text/plain,text/xml,application/xml'],
        ]);

        $assets->store($data['kind'], $request->file('file'), $request->user());

        return back()->with('toast', __('admin_settings.uploaded'));
    }

    public function removeAsset(Request $request, BrandAssets $assets, string $kind): RedirectResponse
    {
        abort_unless(in_array($kind, ['logo', 'icon'], true), 404);
        $assets->remove($kind, $request->user());

        return back()->with('toast', __('common.deleted'));
    }

    public function testMail(Request $request): RedirectResponse
    {
        $to = $request->user()->email;
        try {
            Mail::raw(__('admin_settings.test_mail_body', ['app' => brand_name()]), function ($m) use ($to) {
                $m->to($to)->subject(__('admin_settings.test_mail_subject', ['app' => brand_name()]));
            });
        } catch (\Throwable $e) {
            return back()->withErrors(['mail' => __('admin_settings.test_mail_failed', ['error' => mb_substr($e->getMessage(), 0, 200)])]);
        }

        return back()->with('toast', __('admin_settings.test_mail_sent', ['email' => $to]));
    }

    /**
     * Rules that span several fields.
     */
    private function guard(string $section, array $values, Request $request): void
    {
        if ($section === 'access' && ($values['access.admin_2fa'] ?? false) && ! $request->user()->two_factor_confirmed_at) {
            throw ValidationException::withMessages([SettingsForm::field('access.admin_2fa') => __('admin_settings.errors.need_own_2fa')]);
        }
        if ($section === 'localization' && ! in_array($values['locale.default'], $values['locale.available'], true)) {
            throw ValidationException::withMessages([SettingsForm::field('locale.default') => __('admin_settings.errors.default_locale')]);
        }
    }
}
