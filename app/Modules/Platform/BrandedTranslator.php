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
