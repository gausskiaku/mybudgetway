<?php

use App\Modules\Platform\Settings;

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

if (! function_exists('feature_enabled')) {
    function feature_enabled(string $feature): bool
    {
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
