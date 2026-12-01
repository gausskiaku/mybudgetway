<?php

namespace App\Modules\Platform;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use ZipArchive;

/**
 * The whole site in one AES-256 encrypted zip: database, .env (with APP_KEY),
 * uploaded files and code. Left out because it is rebuilt: vendor, caches, logs,
 * other backups. File names inside a zip stay readable, their contents do not.
 */
class SiteBackup
{
    /** Folders (from the root of the site) that are never copied. */
    private const SKIP = [
        'vendor', 'vendor-old', 'vendor-new', 'node_modules', '.git', 'bootstrap/cache', 'dist', 'build',
        'storage/framework', 'storage/logs', 'storage/app/private/backups', 'public/storage', 'public/hot',
        'deploy/vendor.zip', '.phpunit.cache', '.claude',
    ];

    public function __construct(private DatabaseBackup $database, private ?string $root = null) {}

    public function create(string $password): string
    {
        if (! class_exists(ZipArchive::class) || ! defined('ZipArchive::EM_AES_256')) {
            throw new RuntimeException('ZipArchive with AES encryption is not available.');
        }
        @set_time_limit(300);
        $root = str_replace('\\', '/', rtrim((string) realpath($this->root ?? base_path()), '/\\'));
        $dir = storage_path('app/private/backups');
        @mkdir($dir, 0700, true);
        // A download cut halfway leaves its file behind: never longer than the next backup.
        foreach (glob($dir.'/{mybudgetway-site-*.zip,dump-*.sql}', GLOB_BRACE) ?: [] as $old) {
            if (filemtime($old) < time() - 3600) {
                @unlink($old);
            }
        }

        $name = $dir.'/mybudgetway-site-'.now()->format('Ymd-His').'-'.bin2hex(random_bytes(4)).'.zip';
        $sql = $dir.'/dump-'.bin2hex(random_bytes(8)).'.sql';
        $zip = new ZipArchive;
        try {
            $this->database->dump($sql);
            if ($zip->open($name, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Cannot create the archive.');
            }
            $zip->setPassword($password);
            $this->add($zip, $sql, 'base-de-donnees.sql', $password);
            foreach ($this->files($root) as $path) {
                $this->add($zip, $path, 'site/'.substr(str_replace('\\', '/', $path), strlen($root) + 1), $password);
            }
            $zip->addFromString('RESTAURER.txt', $this->help());
            if (! $zip->setEncryptionName('RESTAURER.txt', ZipArchive::EM_AES_256, $password) || ! $zip->close()) {
                throw new RuntimeException('Cannot write the archive: '.$zip->getStatusString());
            }
        } catch (\Throwable $e) {
            @unlink($name);
            throw $e;
        } finally {
            @unlink($sql);
        }

        return $name;
    }

    private function add(ZipArchive $zip, string $path, string $name, string $password): void
    {
        if (! $zip->addFile($path, $name) || ! $zip->setEncryptionName($name, ZipArchive::EM_AES_256, $password)) {
            throw new RuntimeException('Cannot add a file to the archive.');
        }
    }

    /** @return iterable<string> */
    private function files(string $root): iterable
    {
        $filter = fn (SplFileInfo $f) => ! $f->isLink() && $f->isReadable()
            && ! in_array(substr(str_replace('\\', '/', $f->getPathname()), strlen($root) + 1), self::SKIP, true);
        $tree = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
        foreach (new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator($tree, $filter)) as $file) {
            if ($file->isFile()) {
                yield $file->getPathname();
            }
        }
    }

    private function help(): string
    {
        $commit = app(Versions::class)->commit() ?? 'inconnu';

        return <<<TXT
        MyBudgetWay : sauvegarde complète
        Date : {$this->now()}
        Commit : {$commit}

        ATTENTION : cette archive contient le fichier .env (mots de passe, APP_KEY) et les données
        de tous les utilisateurs. Gardez-la hors du serveur, et son mot de passe ailleurs.

        Contenu
          base-de-donnees.sql   toute la base
          site/                 le code, le .env et les fichiers envoyés (storage/app)
        Pas dans l'archive : vendor (bibliothèques PHP), caches, journaux, autres sauvegardes.

        Restaurer
          1. Ouvrez l'archive avec 7-Zip (l'Explorateur Windows ne lit pas AES-256).
          2. phpMyAdmin : choisissez la base, Importer, base-de-donnees.sql. Les tables sont remplacées.
          3. Envoyez le contenu de site/ dans le dossier du site (le .env et storage/app surtout).
             Gardez la même APP_KEY : sans elle, les notes chiffrées sont perdues.
          4. vendor : s'il manque, relancez Production sur GitHub, ou composer install --no-dev.
          5. Vérifiez DB_* dans le .env, puis relancez Production pour reconstruire les caches.
        TXT;
    }

    private function now(): string
    {
        return now()->toIso8601String();
    }
}
