<?php

namespace App\Modules\Platform;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\SecurityLogger;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Platform settings stored in `platform_settings` (typed, cached).
 * Secret values are encrypted with the application key and are never
 * returned to views: use has() / masked() to show that one is set.
 * Each change is audited with the key name only.
 */
class Settings
{
    public const CACHE_KEY = 'platform_settings.v1';

    /** key => [type, default, secret] — types: string, text, bool, int, json */
    public const DEFINITIONS = [
        // Branding
        'brand.name' => ['string', 'MyBudgetWay', false],
        'brand.tagline_fr' => ['string', '', false],
        'brand.tagline_en' => ['string', '', false],
        'brand.logo' => ['string', '', false],
        'brand.icon' => ['string', '', false],
        'brand.accent' => ['string', '#1F5A44', false],
        'brand.support_email' => ['string', '', false],
        'brand.contact_email' => ['string', '', false],
        // Email (SMTP)
        'mail.mailer' => ['string', '', false],
        'mail.host' => ['string', '', false],
        'mail.port' => ['int', 587, false],
        'mail.encryption' => ['string', 'tls', false],
        'mail.username' => ['string', '', false],
        'mail.password' => ['string', '', true],
        'mail.from_address' => ['string', '', false],
        'mail.from_name' => ['string', '', false],
        'mail.footer_fr' => ['text', '', false],
        'mail.footer_en' => ['text', '', false],
        'mail.recap_style' => ['string', 'rounded', false], // month recap email: rounded | gauges
        // "Continue with Google" (empty = the GOOGLE_* values of .env)
        'google.client_id' => ['string', '', false],
        'google.client_secret' => ['string', '', true],
        // Error alerts
        'alerts.enabled' => ['bool', true, false],
        'alerts.email' => ['string', '', false],
        'alerts.not_found' => ['bool', true, false],
        // Maintenance
        'maintenance.enabled' => ['bool', false, false],
        'maintenance.message_fr' => ['text', '', false],
        'maintenance.message_en' => ['text', '', false],
        'maintenance.ends_at' => ['string', '', false],
        'maintenance.secret' => ['string', '', true],
        // Registration and access
        'access.registration' => ['string', 'open', false], // open | closed | invite
        'access.require_verification' => ['bool', true, false],
        'access.password_min' => ['int', 8, false],
        'access.session_lifetime' => ['int', 120, false],
        'access.admin_2fa' => ['bool', false, false],
        'access.login_attempts' => ['int', 5, false],
        'access.registrations_per_hour' => ['int', 20, false],
        // Localization
        'locale.default' => ['string', 'fr', false],
        'locale.available' => ['json', ['fr', 'en'], false],
        'locale.currency' => ['string', 'CAD', false],
        'locale.date_format' => ['string', 'default', false], // default | dmy | ymd
        // Features
        'features.whatif' => ['bool', true, false],
        'features.goals' => ['bool', true, false],
        'features.debts' => ['bool', true, false],
        'features.circles' => ['bool', true, false],
        'features.exports' => ['bool', true, false],
        'features.import' => ['bool', true, false],
        'features.allowance' => ['bool', true, false],
        'features.pwa_prompt' => ['bool', true, false],
        'features.offline' => ['bool', true, false],
        'features.exchange_rates' => ['bool', true, false],
        'features.month_recap' => ['bool', true, false],
        'rates.last_update' => ['string', '', false],
        // Texts rewritten by the admin: "file.key" => text (empty = built-in text)
        'texts.fr' => ['json', [], false],
        'texts.en' => ['json', [], false],
        // Legal pages (Markdown; empty = built-in text)
        'legal.privacy_fr' => ['text', '', false],
        'legal.privacy_en' => ['text', '', false],
        'legal.terms_fr' => ['text', '', false],
        'legal.terms_en' => ['text', '', false],
        // Landing page (empty = built-in text)
        'landing.hero_title_fr' => ['string', '', false],
        'landing.hero_title_en' => ['string', '', false],
        'landing.hero_value_fr' => ['text', '', false],
        'landing.hero_value_en' => ['text', '', false],
        'landing.cta_primary_fr' => ['string', '', false],
        'landing.cta_primary_en' => ['string', '', false],
        'landing.cta_secondary_fr' => ['string', '', false],
        'landing.cta_secondary_en' => ['string', '', false],
        'landing.faq_fr' => ['json', [], false],
        'landing.faq_en' => ['json', [], false],
        'landing.sections' => ['json', ['how' => true, 'features' => true, 'couples' => true, 'story' => true, 'privacy' => true, 'faq' => true], false],
    ];

    /** @var array<string, mixed>|null */
    private ?array $values = null;

    public function get(string $key, mixed $fallback = null): mixed
    {
        $def = self::DEFINITIONS[$key] ?? throw new InvalidArgumentException("Unknown setting {$key}");
        $all = $this->all();

        if (! array_key_exists($key, $all)) {
            return $fallback ?? $def[1];
        }

        return $all[$key];
    }

    /**
     * True when a (secret) value has been stored.
     */
    public function has(string $key): bool
    {
        $v = $this->all()[$key] ?? null;

        return $v !== null && $v !== '' && $v !== [];
    }

    public function set(string $key, mixed $value, ?User $by = null): void
    {
        [$type, , $secret] = self::DEFINITIONS[$key] ?? throw new InvalidArgumentException("Unknown setting {$key}");

        $stored = match ($type) {
            'bool' => $value ? '1' : '0',
            'int' => (string) (int) $value,
            'json' => json_encode($value, JSON_UNESCAPED_UNICODE),
            default => (string) ($value ?? ''),
        };
        if ($secret && $stored !== '') {
            $stored = Crypt::encryptString($stored);
        }

        DB::table('platform_settings')->updateOrInsert(
            ['key' => $key],
            ['value' => $stored, 'updated_by' => $by?->id, 'updated_at' => now(), 'created_at' => now()],
        );

        // Audit: who changed which key — never the value.
        SecurityLogger::audit('admin.setting.updated', null, [$key], null);

        $this->flush();
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function setMany(array $values, ?User $by = null): void
    {
        foreach ($values as $key => $value) {
            $this->set($key, $value, $by);
        }
    }

    public function flush(): void
    {
        $this->values = null;
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, mixed> decoded values of stored keys
     */
    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        if (! $this->tableExists()) {
            return $this->values = [];
        }

        $raw = Cache::rememberForever(self::CACHE_KEY, fn () => DB::table('platform_settings')->pluck('value', 'key')->all());

        $values = [];
        foreach ($raw as $key => $value) {
            if (! isset(self::DEFINITIONS[$key])) {
                continue;
            }
            [$type, $default, $secret] = self::DEFINITIONS[$key];
            if ($secret && $value !== null && $value !== '') {
                try {
                    $value = Crypt::decryptString($value);
                } catch (\Throwable) {
                    $value = '';
                }
            }
            $values[$key] = match ($type) {
                'bool' => $value === '1',
                'int' => (int) $value,
                'json' => json_decode((string) $value, true) ?? $default,
                default => (string) $value,
            };
        }

        return $this->values = $values;
    }

    private function tableExists(): bool
    {
        static $exists = null;
        if ($exists === true) {
            return true;
        }
        try {
            return $exists = Schema::hasTable('platform_settings');
        } catch (\Throwable) {
            return false;
        }
    }

    // ---- Convenience -------------------------------------------------------

    public function feature(string $name): bool
    {
        return (bool) $this->get('features.'.$name);
    }

    public function localized(string $prefix, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();

        return (string) $this->get($prefix.'_'.($locale === 'fr' ? 'fr' : 'en'));
    }
}
