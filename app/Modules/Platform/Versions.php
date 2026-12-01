<?php

namespace App\Modules\Platform;

use App\Modules\Shared\Support\Installed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The version of the site: its number and what it brought (resources/releases.php,
 * newest first), the exact commit (public/version.txt, written by GitHub) and the
 * deployments that reached the server (table deployments). Each deployment gets the
 * next number by itself (1.4.0, 1.4.1, ...) with the titles of its commits; a higher
 * number written in releases.php takes over.
 */
class Versions
{
    /** @return list<array{version: string, date: string, fr: list<string>, en: list<string>}> */
    public function releases(): array
    {
        return require resource_path('releases.php');
    }

    /** Number of the version online: the one given to this commit when it arrived. */
    public function current(): string
    {
        $row = $this->rowOf($this->commit());

        return $row->version ?? $this->base();
    }

    private function base(): string
    {
        return $this->releases()[0]['version'];
    }

    private function rowOf(?string $commit): ?\stdClass
    {
        return $commit !== null && Installed::deployments() ? DB::table('deployments')->where('commit', $commit)->orderByDesc('id')->first() : null;
    }

    /** The number after the highest one given, or the one of releases.php when it is higher. */
    private function next(): string
    {
        $given = DB::table('deployments')->pluck('version')->all();
        usort($given, 'version_compare');
        $highest = end($given) ?: null;
        if ($highest === null || version_compare($this->base(), $highest, '>')) {
            return $this->base();
        }

        return preg_replace_callback('/\d+$/', fn ($m) => (string) ((int) $m[0] + 1), $highest);
    }

    /**
     * Written versions and automatic ones together, newest first.
     *
     * @return list<array{version: string, date: string, fr: list<string>, en: list<string>}>
     */
    public function news(): array
    {
        $all = $this->releases();
        $written = array_column($all, 'version');
        foreach ($this->deployments() as $d) {
            $notes = json_decode((string) ($d->notes ?? ''), true);
            if ($d->ok && is_array($notes) && $notes !== [] && ! in_array($d->version, $written, true)) {
                $written[] = $d->version;
                $all[] = ['version' => $d->version, 'date' => $d->deployed_at, 'fr' => $notes, 'en' => $notes];
            }
        }
        usort($all, fn ($a, $b) => version_compare($b['version'], $a['version']));

        return $all;
    }

    /**
     * Titles of the commits of this deployment (written by GitHub at the upload).
     *
     * @return list<string>
     */
    protected function changes(): array
    {
        $file = resource_path('changes.json');
        $titles = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return array_slice(array_values(array_filter(is_array($titles) ? $titles : [], 'is_string')), 0, 20);
    }

    public function commit(): ?string
    {
        $file = public_path('version.txt');
        $sha = is_file($file) ? trim((string) file_get_contents($file)) : '';

        return preg_match('/^[0-9a-f]{40}$/', $sha) ? $sha : null;
    }

    /** Address of the repository on GitHub (private: it opens for its owner only). */
    public function repository(): string
    {
        return rtrim((string) config('app.repository_url'), '/');
    }

    /** @return Collection<int, \stdClass> */
    public function deployments(int $limit = 20): Collection
    {
        return Installed::deployments() ? DB::table('deployments')->orderByDesc('deployed_at')->orderByDesc('id')->limit($limit)->get() : collect();
    }

    /** How many migrations of the code have not run on this database. */
    public function pendingMigrations(): int
    {
        $files = array_map(fn ($f) => basename($f, '.php'), glob(database_path('migrations/*.php')) ?: []);

        return count(array_diff($files, DB::table('migrations')->pluck('migration')->all()));
    }

    public function migrationCount(): int
    {
        try {
            return Schema::hasTable('migrations') ? DB::table('migrations')->count() : 0;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * GitHub calls the site before sending files too: the same commit again
     * updates its row instead of adding one. Never stops a deployment.
     */
    public function record(bool $ok, bool $backupOk, int $migrations, ?string $failedStep): void
    {
        try {
            if (! Schema::hasTable('deployments')) {
                return;
            }
            $commit = $this->commit();
            $last = DB::table('deployments')->orderByDesc('id')->first();
            $row = ['ok' => $ok, 'backup_ok' => $backupOk, 'failed_step' => $failedStep, 'checked_at' => now()];
            if ($last !== null && $commit !== null && $last->commit === $commit) {
                DB::table('deployments')->where('id', $last->id)->update($row + ['migrations' => min(65535, $last->migrations + $migrations)]);

                return;
            }
            $row['version'] = $this->next();
            if (Schema::hasColumn('deployments', 'notes')) {
                $row['notes'] = json_encode($this->changes(), JSON_UNESCAPED_UNICODE);
            }
            DB::table('deployments')->insert($row + ['commit' => $commit, 'migrations' => min(65535, $migrations), 'deployed_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
