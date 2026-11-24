<?php

namespace App\Providers;

use App\Modules\Platform\Settings;
use App\Modules\Platform\ThrottledLoginRateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\LoginRateLimiter;

/**
 * Applies admin-editable platform settings at runtime. `.env` values are
 * only the fallback when a setting has not been saved.
 */
class PlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Settings::class);
        $this->app->bind(LoginRateLimiter::class, ThrottledLoginRateLimiter::class);
    }

    public function boot(Settings $settings): void
    {
        $this->apply($settings);
    }

    public function apply(Settings $settings): void
    {
        $all = $settings->all();
        if ($all === []) {
            return;
        }

        $config = [
            'app.name' => $settings->get('brand.name') ?: config('app.name'),
            'session.lifetime' => max(5, min(1440, (int) $settings->get('access.session_lifetime'))),
            'app.locale' => $settings->get('locale.default'),
            'app.available_locales' => array_values(array_intersect(['fr', 'en'], (array) $settings->get('locale.available'))) ?: ['fr', 'en'],
        ];

        if ($settings->get('mail.mailer') !== '') {
            $config['mail.default'] = $settings->get('mail.mailer');
            $config['mail.mailers.smtp.host'] = $settings->get('mail.host') ?: config('mail.mailers.smtp.host');
            $config['mail.mailers.smtp.port'] = $settings->get('mail.port');
            $config['mail.mailers.smtp.scheme'] = $settings->get('mail.encryption') === 'ssl' ? 'smtps' : 'smtp';
            $config['mail.mailers.smtp.username'] = $settings->get('mail.username') ?: null;
            $config['mail.mailers.smtp.password'] = $settings->get('mail.password') ?: null;
        }
        if ($settings->get('mail.from_address') !== '') {
            $config['mail.from.address'] = $settings->get('mail.from_address');
        }
        $config['mail.from.name'] = $settings->get('mail.from_name') ?: $config['app.name'];

        config($config);
    }
}
