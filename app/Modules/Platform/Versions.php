<?php

namespace App\Modules\Platform;

use App\Modules\Shared\Support\Installed;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The version of the site: its number and what it brought (resources/releases.php,
 * newest first), the exact commit (public/version.txt, written by GitHub) and the
 * deployments that reached the server (table deployments).
 */
class Versions
{
    /** @return list<array{version: string, date: string, fr: list<string>, en: list<string>}> */
    public function releases(): array
    {
        return require resource_path('releases.php');
    }

    public function current(): string
    {
        return $this->releases()[0]['version'];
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
            $row = ['version' => $this->current(), 'ok' => $ok, 'backup_ok' => $backupOk, 'failed_step' => $failedStep, 'checked_at' => now()];
            if ($last !== null && $commit !== null && $last->commit === $commit) {
                DB::table('deployments')->where('id', $last->id)->update($row + ['migrations' => min(65535, $last->migrations + $migrations)]);

                return;
            }
            DB::table('deployments')->insert($row + ['commit' => $commit, 'migrations' => min(65535, $migrations), 'deployed_at' => now()]);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
