<?php

namespace App\Modules\Platform;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Deletes the leftover files that pile up on a shared hosting account, whose
 * quota also counts files. Only what is listed here is ever touched: never the
 * database, the uploaded images, the .env, nor the compiled views in use.
 */
class StorageCleaner
{
    public const LOG_DAYS = 14;

    public const SESSION_DAYS = 7;

    /** Database copies made before each deployment: always this many are kept. */
    public const KEEP_BACKUPS = 3;

    private const DAY = 86400;

    public function __construct(private ?string $root = null) {}

    /** @return array<string, int> what was deleted => number of files */
    public function run(): array
    {
        $storage = $this->path('storage');

        return [
            'logs' => $this->older("$storage/logs/*.log", self::LOG_DAYS),
            'sessions' => $this->older("$storage/framework/sessions/*", self::SESSION_DAYS),
            'cache' => $this->expiredCache("$storage/framework/cache/data"),
            'temporary files' => $this->older("$storage/app/private/imports/*", 1)
                + $this->older("$storage/app/private/livewire-tmp/*", 1),
            'interrupted backups' => $this->older("$storage/app/private/backups/mybudgetway-site-*.zip", 1)
                + $this->older("$storage/app/private/backups/dump-*.sql", 1),
            'old deployment backups' => $this->oldBackups("$storage/app/private/backups"),
            'old libraries' => $this->oldLibraries(),
        ];
    }

    private function older(string $pattern, int $days): int
    {
        $limit = time() - $days * self::DAY;

        return count(array_filter(glob($pattern) ?: [], fn ($f) => is_file($f) && filemtime($f) < $limit && @unlink($f)));
    }

    /** A cache file starts with its expiry time (10 digits). */
    private function expiredCache(string $dir): int
    {
        $count = 0;
        foreach ($this->files($dir) as $file) {
            $expires = (string) @file_get_contents($file, false, null, 0, 10);
            if (preg_match('/^\d{10}$/', $expires) && (int) $expires < time() && @unlink($file)) {
                $count++;
            }
        }

        return $count;
    }

    private function oldBackups(string $dir): int
    {
        // The date is in the name: mybudgetway-backup-20261214-184715.zip
        $all = glob($dir.'/mybudgetway-backup-*.zip') ?: [];
        sort($all);

        return count(array_filter(array_slice($all, 0, -self::KEEP_BACKUPS), fn ($f) => @unlink($f)));
    }

    /** Copies of vendor/ left by a deployment that was cut short; never vendor/ itself. */
    private function oldLibraries(): int
    {
        $count = 0;
        foreach (['vendor.new', 'vendor.old', 'vendor-new', 'vendor-old'] as $name) {
            $dir = $this->path($name);
            // Not younger than a day: a deployment may be running.
            if (! is_dir($dir) || is_link($dir) || max(filemtime($dir), filectime($dir)) > time() - self::DAY || ! is_file($this->path('vendor/autoload.php'))) {
                continue;
            }
            foreach ($this->files($dir) as $file) {
                $count += @unlink($file) ? 1 : 0;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $sub) {
                @rmdir($sub->getPathname());
            }
            @rmdir($dir);
        }

        return $count;
    }

    /** @return list<string> */
    private function files(string $dir): array
    {
        if (! is_dir($dir)) {
            return [];
        }
        $files = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->isFile() || $file->isLink()) {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    private function path(string $path): string
    {
        return ($this->root ?? base_path()).'/'.$path;
    }
}
