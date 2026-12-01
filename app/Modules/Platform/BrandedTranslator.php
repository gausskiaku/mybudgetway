<?php

namespace App\Modules\Platform;

use Illuminate\Translation\Translator;

/**
 * Translator that swaps the built-in product name for the brand name set
 * by the platform admin, so every translated string (titles, emails,
 * landing page, legal pages) follows the branding without extra params.
 */
class BrandedTranslator extends Translator
{
    public const DEFAULT_NAME = 'MyBudgetWay';

    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = parent::get($key, $replace, $locale, $fallback);

        return $this->brand($line);
    }

    /**
     * A text rewritten by the admin (Administration > Texts) replaces the
     * built-in one, in its language, with the same placeholders.
     */
    protected function getLine($namespace, $group, $locale, $item, array $replace)
    {
        if ($namespace === '*' && is_string($item)) {
            $custom = settings()->all()['texts.'.($locale === 'fr' ? 'fr' : 'en')][$group.'.'.$item] ?? null;
            if (is_string($custom) && $custom !== '') {
                return $this->makeReplacements($custom, $replace);
            }
        }

        return parent::getLine($namespace, $group, $locale, $item, $replace);
    }

    /**
     * French elision: "de :month" + "octobre" gives "d’octobre", not
     * "de octobre" (also "avril", "août", names starting with a vowel or a
     * mute h). Only the words that come from a replacement are touched.
     */
    protected function makeReplacements($line, array $replace)
    {
        if (is_string($line) && str_starts_with((string) $this->getLocale(), 'fr')) {
            foreach ($replace as $key => $value) {
                if (is_string($value) && self::startsWithVowel($value)) {
                    $line = preg_replace('/\b([dD])e :'.preg_quote((string) $key, '/').'\b/u', '$1’:'.$key, $line);
                }
            }
        }

        return parent::makeReplacements($line, $replace);
    }

    public static function startsWithVowel(string $value): bool
    {
        return (bool) preg_match('/^(?:[aeiouyàâäéèêëîïôöûùü]|h(?!a(?:ut|ricot|ïr)))/iu', $value);
    }

    private function brand(mixed $line): mixed
    {
        $name = brand_name();
        if ($name === self::DEFAULT_NAME) {
            return $line;
        }
        if (is_string($line)) {
            return str_replace(self::DEFAULT_NAME, $name, $line);
        }
        if (is_array($line)) {
            array_walk_recursive($line, function (&$v) use ($name) {
                if (is_string($v)) {
                    $v = str_replace(self::DEFAULT_NAME, $name, $v);
                }
            });
        }

        return $line;
    }
}
