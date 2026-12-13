<?php

namespace App\Modules\Admin;

/**
 * Field definitions of the admin settings sections (rendered generically).
 * input: text | email | textarea | number | select | bool | color | secret | datetime | checkboxes | faq
 */
class SettingsForm
{
    public const SECTIONS = ['branding', 'mail', 'google', 'alerts', 'maintenance', 'access', 'localization', 'features', 'legal', 'landing'];

    /**
     * @return list<array{key: string, input: string, rules: array, options?: array, min?: int, max?: int}>
     */
    public static function fields(string $section): array
    {
        return match ($section) {
            'branding' => [
                ['key' => 'brand.name', 'input' => 'text', 'rules' => ['required', 'string', 'max:40']],
                ['key' => 'brand.tagline_fr', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:120']],
                ['key' => 'brand.tagline_en', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:120']],
                ['key' => 'brand.accent', 'input' => 'color', 'rules' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/']],
                ['key' => 'brand.support_email', 'input' => 'email', 'rules' => ['nullable', 'email', 'max:255']],
                ['key' => 'brand.contact_email', 'input' => 'email', 'rules' => ['nullable', 'email', 'max:255']],
            ],
            'mail' => [
                ['key' => 'mail.mailer', 'input' => 'select', 'options' => ['' => 'env', 'smtp' => 'smtp', 'log' => 'log'], 'rules' => ['nullable', 'in:smtp,log']],
                ['key' => 'mail.host', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:255']],
                ['key' => 'mail.port', 'input' => 'number', 'min' => 1, 'max' => 65535, 'rules' => ['nullable', 'integer', 'between:1,65535']],
                ['key' => 'mail.encryption', 'input' => 'select', 'options' => ['tls' => 'TLS', 'ssl' => 'SSL', 'none' => 'none'], 'rules' => ['required', 'in:tls,ssl,none']],
                ['key' => 'mail.username', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:255']],
                ['key' => 'mail.password', 'input' => 'secret', 'rules' => ['nullable', 'string', 'max:255']],
                ['key' => 'mail.from_address', 'input' => 'email', 'rules' => ['nullable', 'email', 'max:255']],
                ['key' => 'mail.from_name', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:80']],
                ['key' => 'mail.footer_fr', 'input' => 'textarea', 'rules' => ['nullable', 'string', 'max:300']],
                ['key' => 'mail.footer_en', 'input' => 'textarea', 'rules' => ['nullable', 'string', 'max:300']],
                ['key' => 'mail.recap_style', 'input' => 'select', 'options' => ['rounded' => 'rounded', 'gauges' => 'gauges'], 'rules' => ['required', 'in:rounded,gauges']],
            ],
            'google' => [
                ['key' => 'google.client_id', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^\S+$/']],
                ['key' => 'google.client_secret', 'input' => 'secret', 'rules' => ['nullable', 'string', 'max:255', 'regex:/^\S+$/']],
            ],
            'alerts' => [
                ['key' => 'alerts.enabled', 'input' => 'bool', 'rules' => ['boolean']],
                ['key' => 'alerts.not_found', 'input' => 'bool', 'rules' => ['boolean']],
                ['key' => 'alerts.email', 'input' => 'email', 'rules' => ['nullable', 'email', 'max:255']],
            ],
            'maintenance' => [
                ['key' => 'maintenance.enabled', 'input' => 'bool', 'rules' => ['boolean']],
                ['key' => 'maintenance.message_fr', 'input' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
                ['key' => 'maintenance.message_en', 'input' => 'textarea', 'rules' => ['nullable', 'string', 'max:1000']],
                ['key' => 'maintenance.ends_at', 'input' => 'datetime', 'rules' => ['nullable', 'date']],
                ['key' => 'maintenance.secret', 'input' => 'secret', 'rules' => ['nullable', 'string', 'min:16', 'max:64', 'alpha_num']],
            ],
            'access' => [
                ['key' => 'access.registration', 'input' => 'select', 'options' => ['open' => 'open', 'invite' => 'invite', 'closed' => 'closed'], 'rules' => ['required', 'in:open,invite,closed']],
                ['key' => 'access.require_verification', 'input' => 'bool', 'rules' => ['boolean']],
                ['key' => 'access.password_min', 'input' => 'number', 'min' => 8, 'max' => 64, 'rules' => ['required', 'integer', 'between:8,64']],
                ['key' => 'access.session_lifetime', 'input' => 'number', 'min' => 5, 'max' => 1440, 'rules' => ['required', 'integer', 'between:5,1440']],
                ['key' => 'access.admin_2fa', 'input' => 'bool', 'rules' => ['boolean']],
                ['key' => 'access.login_attempts', 'input' => 'number', 'min' => 3, 'max' => 50, 'rules' => ['required', 'integer', 'between:3,50']],
                ['key' => 'access.registrations_per_hour', 'input' => 'number', 'min' => 1, 'max' => 500, 'rules' => ['required', 'integer', 'between:1,500']],
            ],
            'localization' => [
                ['key' => 'locale.default', 'input' => 'select', 'options' => ['fr' => 'Français', 'en' => 'English'], 'rules' => ['required', 'in:fr,en']],
                ['key' => 'locale.available', 'input' => 'checkboxes', 'options' => ['fr' => 'Français', 'en' => 'English'], 'rules' => ['required', 'array', 'min:1'], 'item_rules' => ['in:fr,en']],
                ['key' => 'locale.currency', 'input' => 'select', 'options' => ['CAD' => 'CAD', 'USD' => 'USD', 'EUR' => 'EUR', 'GBP' => 'GBP', 'CHF' => 'CHF', 'XAF' => 'XAF', 'XOF' => 'XOF', 'MAD' => 'MAD'], 'rules' => ['required', 'in:CAD,USD,EUR,GBP,CHF,XAF,XOF,MAD']],
                ['key' => 'locale.date_format', 'input' => 'select', 'options' => ['default' => 'default', 'dmy' => 'dmy', 'ymd' => 'ymd'], 'rules' => ['required', 'in:default,dmy,ymd']],
            ],
            'features' => array_map(fn ($key) => ['key' => $key, 'input' => 'bool', 'rules' => ['boolean']], ['features.whatif', 'features.goals', 'features.debts', 'features.circles', 'features.exports', 'features.import', 'features.allowance', 'features.pwa_prompt', 'features.offline', 'features.exchange_rates', 'features.month_recap']),
            'legal' => [
                ['key' => 'legal.privacy_fr', 'input' => 'textarea', 'rows' => 10, 'rules' => ['nullable', 'string', 'max:20000']],
                ['key' => 'legal.privacy_en', 'input' => 'textarea', 'rows' => 10, 'rules' => ['nullable', 'string', 'max:20000']],
                ['key' => 'legal.terms_fr', 'input' => 'textarea', 'rows' => 10, 'rules' => ['nullable', 'string', 'max:20000']],
                ['key' => 'legal.terms_en', 'input' => 'textarea', 'rows' => 10, 'rules' => ['nullable', 'string', 'max:20000']],
            ],
            'landing' => [
                ['key' => 'landing.sections', 'input' => 'checkboxes', 'options' => ['how' => 'how', 'features' => 'features', 'couples' => 'couples', 'story' => 'story', 'privacy' => 'privacy', 'faq' => 'faq'], 'rules' => ['nullable', 'array'], 'item_rules' => ['in:how,features,couples,story,privacy,faq'], 'assoc' => true],
                ['key' => 'landing.hero_title_fr', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:120']],
                ['key' => 'landing.hero_title_en', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:120']],
                ['key' => 'landing.hero_value_fr', 'input' => 'textarea', 'rules' => ['nullable', 'string', 'max:400']],
                ['key' => 'landing.hero_value_en', 'input' => 'textarea', 'rules' => ['nullable', 'string', 'max:400']],
                ['key' => 'landing.cta_primary_fr', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:40']],
                ['key' => 'landing.cta_primary_en', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:40']],
                ['key' => 'landing.cta_secondary_fr', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:40']],
                ['key' => 'landing.cta_secondary_en', 'input' => 'text', 'rules' => ['nullable', 'string', 'max:40']],
                ['key' => 'landing.faq_fr', 'input' => 'faq', 'rows' => 8, 'rules' => ['nullable', 'string', 'max:10000']],
                ['key' => 'landing.faq_en', 'input' => 'faq', 'rows' => 8, 'rules' => ['nullable', 'string', 'max:10000']],
            ],
            default => abort(404),
        };
    }

    /**
     * HTML form field name for a key ("brand.name" → "brand__name").
     */
    public static function field(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    /**
     * "Q: …\nA: …" blocks ⇄ [['q' => …, 'a' => …], …]
     *
     * @return list<array{q: string, a: string}>
     */
    public static function parseFaq(?string $text): array
    {
        $items = [];
        $current = null;
        foreach (preg_split('/\R/', (string) $text) as $line) {
            $line = trim($line);
            if (preg_match('/^(Q|Question)\s*:\s*(.+)$/iu', $line, $m)) {
                if ($current && $current['q'] !== '' && $current['a'] !== '') {
                    $items[] = $current;
                }
                $current = ['q' => mb_substr($m[2], 0, 200), 'a' => ''];
            } elseif (preg_match('/^(A|R|Answer|Réponse)\s*:\s*(.+)$/iu', $line, $m) && $current) {
                $current['a'] = mb_substr($m[2], 0, 1000);
            } elseif ($line !== '' && $current && $current['a'] !== '') {
                $current['a'] = mb_substr($current['a'].' '.$line, 0, 1000);
            }
        }
        if ($current && $current['q'] !== '' && $current['a'] !== '') {
            $items[] = $current;
        }

        return array_slice($items, 0, 12);
    }

    public static function faqText(array $items): string
    {
        return implode("\n\n", array_map(fn ($i) => 'Q: '.$i['q']."\nA: ".$i['a'], $items));
    }
}
