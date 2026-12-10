<?php

namespace App\Providers;

use App\Modules\Platform\BrandedTranslator;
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

        // Brand name in every translated string.
        $this->app->extend('translator', function ($translator) {
            $branded = new BrandedTranslator($translator->getLoader(), $translator->getLocale());
            $branded->setFallback($translator->getFallback());

            return $branded;
        });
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
        // Answers to automatic messages reach a person.
        if ($settings->get('brand.support_email') !== '') {
            $config['mail.reply_to'] = ['address' => $settings->get('brand.support_email'), 'name' => $config['app.name']];
        }
        $config['mail.from.name'] = $settings->get('mail.from_name') ?: $config['app.name'];

        // "Continue with Google": keys saved in the admin win over .env.
        if ($settings->get('google.client_id') !== '') {
            $config['services.google.client_id'] = $settings->get('google.client_id');
        }
        if ($settings->get('google.client_secret') !== '') {
            $config['services.google.client_secret'] = $settings->get('google.client_secret');
        }

        config($config);
    }
}
