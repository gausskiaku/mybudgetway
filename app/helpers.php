<?php

use App\Modules\Debts\Services\DebtService;
use App\Modules\Platform\Settings;
use App\Modules\Workspaces\Services\WorkspaceService;

if (! function_exists('settings')) {
    /**
     * Platform settings (admin-editable). settings('brand.name').
     */
    function settings(?string $key = null): mixed
    {
        $settings = app(Settings::class);

        return $key === null ? $settings : $settings->get($key);
    }
}

if (! function_exists('brand_name')) {
    function brand_name(): string
    {
        return (string) (settings('brand.name') ?: 'MyBudgetWay');
    }
}

if (! function_exists('brand_mail_logo_url')) {
    /**
     * Absolute PNG address: mail clients do not show SVG nor relative images.
     */
    function brand_mail_logo_url(): string
    {
        $path = settings()->has('brand.icon') ? route('brand.asset', 'icon-192', false) : '/icons/icon-192.png';

        return rtrim((string) config('app.url'), '/').$path;
    }
}

if (! function_exists('brand_tagline')) {
    /**
     * Admin tagline in the current language, else the built-in one.
     */
    function brand_tagline(): string
    {
        $custom = (string) settings('brand.tagline_'.(app()->getLocale() === 'fr' ? 'fr' : 'en'));

        return $custom !== '' ? $custom : __('common.tagline');
    }
}

if (! function_exists('localized_setting')) {
    /**
     * A *_fr / *_en setting in the current language, or $default when empty.
     */
    function localized_setting(string $prefix, ?string $default = null): mixed
    {
        $value = settings($prefix.'_'.(app()->getLocale() === 'fr' ? 'fr' : 'en'));

        return ($value === '' || $value === [] || $value === null) ? $default : $value;
    }
}

if (! function_exists('suspended_message')) {
    /**
     * "Account suspended" with the support address from the admin settings.
     */
    function suspended_message(): string
    {
        $email = (string) settings('brand.support_email');

        return $email !== '' ? __('auth.suspended_with', ['email' => $email]) : __('auth.suspended_no_email');
    }
}

if (! function_exists('invitation_email')) {
    /**
     * Email of the invitation opened in this browser (kept in the session,
     * never in a URL), to prefill the sign-up and login forms.
     */
    function invitation_email(): ?string
    {
        $token = session('invitation_token');

        return $token ? app(WorkspaceService::class)->findByToken((string) $token)?->email : null;
    }
}

if (! function_exists('feature_enabled')) {
    function feature_enabled(string $feature): bool
    {
        // Debts: hidden until their tables exist (code online before the migration).
        if ($feature === 'debts' && ! DebtService::installed()) {
            return false;
        }

        return app(Settings::class)->feature($feature);
    }
}

if (! function_exists('brand_icon_url')) {
    /**
     * Logo shown in headers: the uploaded logo, else the built-in icon.
     */
    function brand_icon_url(): string
    {
        return settings('brand.logo') ? route('brand.asset', 'logo') : '/icons/icon.svg';
    }
}

if (! function_exists('currency_name')) {
    /**
     * The currency's name in the current language, lower case ("euro",
     * "dollar canadien", "canadian dollar"); the code when unknown.
     */
    function currency_name(?string $code): string
    {
        $code = strtoupper((string) $code);
        try {
            $bundle = ResourceBundle::create(app()->getLocale(), 'ICUDATA-curr');
            $name = $bundle ? ($bundle['Currencies'][$code][1] ?? null) : null;
        } catch (Throwable) {
            $name = null;
        }

        return $name ? mb_strtolower($name) : $code;
    }
}

if (! function_exists('localized_url')) {
    /**
     * The address of a public page in a given language, for search engines:
     * the default language has no parameter, the others carry ?lang=xx
     * (read by SetLocale). Other query parameters are dropped.
     */
    function localized_url(string $locale, ?string $url = null): string
    {
        $url = $url ?? url()->current();

        return $locale === config('app.default_locale') ? $url : $url.'?lang='.$locale;
    }
}
