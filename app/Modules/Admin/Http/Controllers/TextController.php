<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Every sentence of the app (buttons, emails, help, home page) can be
 * rewritten in both languages without touching the code. Nothing is lost: an
 * empty text gives the built-in one back.
 */
class TextController extends Controller
{
    private const LIMIT = 40;

    /** Kept out: texts of the framework and of this administration. */
    private const HIDDEN = ['validation', 'attributes', 'admin', 'admin_settings', 'install', 'pagination'];

    public function __construct(private Settings $settings) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $group = (string) $request->query('group', '');
        $custom = ['fr' => (array) $this->settings->get('texts.fr'), 'en' => (array) $this->settings->get('texts.en')];
        $rows = [];
        foreach ($this->builtIn('fr') as $key => $fr) {
            $en = $this->builtIn('en')[$key] ?? '';
            $row = ['key' => $key, 'fr' => $fr, 'en' => $en, 'custom_fr' => $custom['fr'][$key] ?? '', 'custom_en' => $custom['en'][$key] ?? ''];
            $changed = $row['custom_fr'] !== '' || $row['custom_en'] !== '';
            $matches = match (true) {
                $search !== '' => $this->contains(implode("\n", $row), $search) && ($group === '' || $group === 'changed' || str_starts_with($key, $group.'.')),
                $group === 'changed' => $changed,
                $group !== '' => str_starts_with($key, $group.'.'),
                default => $changed,
            };
            if ($matches && ($group !== 'changed' || $changed)) {
                $rows[] = $row + ['changed' => $changed];
            }
        }

        return view('admin.texts', [
            'rows' => array_slice($rows, 0, self::LIMIT),
            'total' => count($rows),
            'search' => $search,
            'group' => $group,
            'groups' => collect($this->builtIn('fr'))->keys()->map(fn ($k) => explode('.', $k)[0])->unique()->sort()->values()->all(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'key' => ['required', 'string', Rule::in(array_keys($this->builtIn('fr')))],
            'fr' => ['nullable', 'string', 'max:2000'],
            'en' => ['nullable', 'string', 'max:2000'],
        ]);
        foreach (['fr', 'en'] as $locale) {
            $text = str_replace("\r", '', trim((string) ($data[$locale] ?? '')));
            $original = $this->builtIn($locale)[$data['key']] ?? '';
            $this->assertPlaceholders($locale, $original, $text);
            $all = (array) $this->settings->get('texts.'.$locale);
            unset($all[$data['key']]);
            if ($text !== '' && $text !== $original) {
                $all[$data['key']] = $text;
            }
            $this->settings->set('texts.'.$locale, $all, $request->user());
        }

        return back()->with('toast', __('common.saved'));
    }

    /**
     * ":name", ":amount"… are filled by the app: an unknown one would show as
     * is, a missing plural form would break the sentence.
     */
    private function assertPlaceholders(string $locale, string $original, string $text): void
    {
        if ($text === '') {
            return;
        }
        $names = function (string $s) {
            preg_match_all('/(?<![\w:]):([a-z_]+)/i', $s, $m);

            return array_unique(array_map('mb_strtolower', $m[1]));
        };
        $unknown = array_diff($names($text), $names($original));
        if ($unknown !== []) {
            throw ValidationException::withMessages([$locale => __('admin.texts.unknown', ['names' => ':'.implode(', :', $unknown)])]);
        }
        if (substr_count($original, '|') !== substr_count($text, '|')) {
            throw ValidationException::withMessages([$locale => __('admin.texts.plural')]);
        }
    }

    /** @return array<string, string> "file.key" => built-in text */
    private function builtIn(string $locale): array
    {
        static $cache = [];

        return $cache[$locale] ??= collect(glob(lang_path($locale.'/*.php')))
            ->reject(fn ($file) => in_array(basename($file, '.php'), self::HIDDEN, true))
            ->flatMap(fn ($file) => Arr::dot([basename($file, '.php') => require $file]))
            ->filter(fn ($v) => is_string($v))->all();
    }

    private function contains(string $haystack, string $needle): bool
    {
        return mb_stripos($haystack, $needle) !== false;
    }
}
