<?php

namespace App\Modules\Platform;

use Illuminate\Support\Str;

/**
 * The user guide. One Markdown file per topic and language in
 * resources/guide/{fr,en}/{topic}.md: first line "# Title", then one
 * summary paragraph, then the sections. Pictures: ![text](img:name), files
 * public/guide-images/{locale}/{name}.webp (scripts/guide-captures.cjs). A topic is
 * added by listing it here and writing its two files.
 */
class Guide
{
    /** group => [topic => [icon, feature that must be on (or null)]] */
    public const GROUPS = [
        'basics' => ['start' => ['sparkle', null], 'overview' => ['home', null], 'transactions' => ['list', null], 'install' => ['phone', null]],
        'plan' => ['planning' => ['calendar', null], 'lines' => ['grip', null], 'income' => ['income', null], 'recurring' => ['repeat', null]],
        'money' => ['goals' => ['target', 'goals'], 'circles' => ['users', 'circles'], 'debts' => ['debt', 'debts'], 'wealth' => ['piggy', null]],
        'together' => ['members' => ['users', null], 'household' => ['wallet', null], 'closing' => ['check', null], 'allowance' => ['gift', 'allowance']],
        'further' => ['reports' => ['chart', null], 'whatif' => ['whatif', 'whatif'], 'import' => ['upload', 'import']],
        'account' => ['settings' => ['settings', null], 'account' => ['shield', null]],
    ];

    /** Page of the app (route name prefix) => topic opened by its "?" link. */
    private const CONTEXT = [
        'workspace.dashboard' => 'overview', 'workspace.onboarding' => 'start', 'workspace.planning' => 'planning', 'workspace.categories' => 'lines',
        'workspace.income' => 'income', 'workspace.recurring' => 'recurring', 'workspace.transactions' => 'transactions', 'workspace.goals' => 'goals',
        'workspace.circles' => 'circles', 'workspace.debts' => 'debts', 'workspace.wealth' => 'wealth', 'workspace.household.settlement' => 'closing', 'workspace.household' => 'household',
        'workspace.allowances' => 'allowance', 'allowance-requests' => 'allowance', 'workspace.reports' => 'reports', 'workspace.whatif' => 'whatif',
        'workspace.import' => 'import', 'workspace.members' => 'members', 'workspaces.create' => 'members', 'workspace.settings' => 'settings', 'settings' => 'settings',
    ];

    /**
     * @return array<string, array<string, array{icon: string, title: string, summary: string}>> topics by group, without those switched off
     */
    public function groups(?string $locale = null): array
    {
        $out = [];
        foreach (self::GROUPS as $group => $topics) {
            foreach ($topics as $topic => [$icon, $feature]) {
                if ($feature === null || feature_enabled($feature)) {
                    [$title, $summary] = $this->head($topic, $locale);
                    $out[$group][$topic] = ['icon' => $icon, 'title' => $title, 'summary' => $summary];
                }
            }
        }

        return $out;
    }

    /**
     * @return array{title: string, summary: string, html: string}|null
     */
    public function topic(string $topic, ?string $locale = null): ?array
    {
        $locale = $this->locale($locale);
        if (! collect($this->groups($locale))->contains(fn ($topics) => isset($topics[$topic]))) {
            return null;
        }
        [$title, $summary, $body] = $this->head($topic, $locale);
        $body = preg_replace_callback('/!\[([^\]]*)\]\(img:([a-z-]+)\)/', function ($m) use ($locale) {
            $file = "guide-images/{$locale}/{$m[2]}.webp";

            return is_file(public_path($file)) ? '!['.$m[1].'](/'.$file.')' : '';
        }, $body);
        $html = Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false]);

        return ['title' => $title, 'summary' => $summary, 'html' => str_replace('<img ', '<img loading="lazy" width="390" height="844" ', $html)];
    }

    public static function forRoute(string $route): ?string
    {
        foreach (self::CONTEXT as $name => $topic) {
            if ($route === $name || str_starts_with($route, $name.'.')) {
                return $topic;
            }
        }

        return null;
    }

    /** @return array{0: string, 1: string, 2: string} title, summary, body */
    private function head(string $topic, ?string $locale): array
    {
        $text = str_replace('MyBudgetWay', brand_name(), (string) @file_get_contents(resource_path('guide/'.$this->locale($locale)."/{$topic}.md")));
        $parts = explode("\n", str_replace("\r", '', $text), 3);

        return [trim(ltrim($parts[0] ?? '', '# ')), trim($parts[1] ?? ''), $parts[2] ?? ''];
    }

    private function locale(?string $locale): string
    {
        return ($locale ?? app()->getLocale()) === 'fr' ? 'fr' : 'en';
    }
}
