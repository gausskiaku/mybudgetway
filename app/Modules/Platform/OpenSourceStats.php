<?php

namespace App\Modules\Platform;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Public interest in the open source code, read from GitHub: stars, forks,
 * release downloads, and (with a token) clones and visits of the repository.
 *
 * Nothing is collected from the copies people run at home: there is no
 * telemetry. Only GitHub's own counters for the repository are read.
 *
 * Shown in Admin > Statistics when GITHUB_STATS=true or GITHUB_STATS_TOKEN is
 * set. GitHub keeps clones and visits for 14 days only, so each day is kept
 * here as it comes in, to show a running total.
 */
class OpenSourceStats
{
    public const CACHE_KEY = 'opensource.stats';

    public const HISTORY_KEY = 'opensource.traffic_days';

    private const API = 'https://api.github.com/repos/';

    public function enabled(): bool
    {
        return $this->repository() !== null
            && ((bool) config('services.github_stats.enabled') || $this->token() !== '');
    }

    /** "owner/name" from REPOSITORY_URL, when it is a GitHub address. */
    public function repository(): ?string
    {
        $url = (string) config('app.repository_url');
        if (preg_match('#^https://github\.com/([A-Za-z0-9_.-]+)/([A-Za-z0-9_.-]+?)(?:\.git)?/?$#', $url, $m)) {
            return $m[1].'/'.$m[2];
        }

        return null;
    }

    public function hasToken(): bool
    {
        return $this->token() !== '';
    }

    /**
     * Cached for an hour (ten minutes after a failure).
     *
     * @return array{ok: bool, repository: string, stars: ?int, forks: ?int, watchers: ?int, downloads: ?int, releases: ?int, latest: ?string, traffic: ?array, fetched_at: string}|null
     */
    public function get(): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }
        $stats = $this->fetch();
        Cache::put(self::CACHE_KEY, $stats, $stats['ok'] ? 3600 : 600);

        return $stats;
    }

    public function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, mixed> */
    public function fetch(): array
    {
        $repo = (string) $this->repository();
        $stats = ['ok' => false, 'repository' => $repo, 'stars' => null, 'forks' => null, 'watchers' => null,
            'downloads' => null, 'releases' => null, 'latest' => null, 'traffic' => null, 'fetched_at' => now()->toIso8601String()];

        $info = $this->call($repo);
        if (! is_array($info)) {
            return $stats;
        }
        $stats['ok'] = true;
        $stats['stars'] = (int) ($info['stargazers_count'] ?? 0);
        $stats['forks'] = (int) ($info['forks_count'] ?? 0);
        $stats['watchers'] = (int) ($info['subscribers_count'] ?? 0);

        $releases = $this->call($repo.'/releases', ['per_page' => 100]);
        if (is_array($releases)) {
            $stats['releases'] = count($releases);
            $stats['latest'] = $releases[0]['tag_name'] ?? null;
            $stats['downloads'] = (int) array_sum(Arr::flatten((array) data_get($releases, '*.assets.*.download_count', [])));
        }

        if ($this->hasToken()) {
            $clones = $this->call($repo.'/traffic/clones');
            $views = $this->call($repo.'/traffic/views');
            if (is_array($clones) && is_array($views)) {
                $stats['traffic'] = $this->remember($clones, $views);
            }
        }

        return $stats;
    }

    /**
     * Merges GitHub's last 14 days into the kept history, then sums it.
     *
     * @return array{clones: int, cloners_14d: int, views: int, visitors_14d: int, since: ?string}
     */
    private function remember(array $clones, array $views): array
    {
        $days = (array) Cache::get(self::HISTORY_KEY, []);
        foreach ([['clones', $clones], ['views', $views]] as [$kind, $data]) {
            foreach ((array) ($data[$kind] ?? []) as $day) {
                $date = substr((string) ($day['timestamp'] ?? ''), 0, 10);
                if ($date !== '') {
                    $days[$date][$kind] = (int) ($day['count'] ?? 0);
                }
            }
        }
        ksort($days);
        Cache::forever(self::HISTORY_KEY, $days);

        return [
            'clones' => array_sum(array_column($days, 'clones')),
            'cloners_14d' => (int) ($clones['uniques'] ?? 0),
            'views' => array_sum(array_column($days, 'views')),
            'visitors_14d' => (int) ($views['uniques'] ?? 0),
            'since' => array_key_first($days),
        ];
    }

    private function call(string $path, array $query = []): ?array
    {
        try {
            $request = Http::timeout(8)->connectTimeout(4)->acceptJson()
                ->withHeaders(['X-GitHub-Api-Version' => '2022-11-28', 'User-Agent' => 'MyBudgetWay']);
            if ($this->hasToken()) {
                $request = $request->withToken($this->token());
            }
            $response = $request->get(self::API.$path, $query);

            return $response->successful() && is_array($response->json()) ? $response->json() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function token(): string
    {
        return trim((string) config('services.github_stats.token'));
    }
}
