<?php

namespace App\Modules\Platform;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * Full database dump (structure + data, every table, generically) packed
 * in an AES-256 encrypted zip. The password is chosen at download time and
 * never stored. Used by platform admins with two-step verification.
 */
class DatabaseBackup
{
    public function create(string $password): string
    {
        if (! class_exists(ZipArchive::class) || ! defined('ZipArchive::EM_AES_256')) {
            throw new RuntimeException('ZipArchive with AES encryption is not available.');
        }

        $dir = storage_path('app/private/backups');
        @mkdir($dir, 0700, true);
        $sqlPath = $dir.'/dump-'.bin2hex(random_bytes(8)).'.sql';
        $zipPath = $dir.'/mybudgetway-backup-'.now()->format('Ymd-His').'.zip';

        $this->dump($sqlPath);

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($sqlPath);
            throw new RuntimeException('Cannot create the archive.');
        }
        $zip->setPassword($password);
        $zip->addFile($sqlPath, 'database.sql');
        $zip->setEncryptionName('database.sql', ZipArchive::EM_AES_256, $password);
        $zip->close();
        @unlink($sqlPath);

        return $zipPath;
    }

    private function dump(string $path): void
    {
        $pdo = DB::connection()->getPdo();
        $out = fopen($path, 'w');
        fwrite($out, '-- Database backup '.now()->toIso8601String()."\nSET FOREIGN_KEY_CHECKS=0;\n\n");

        foreach (DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"') as $row) {
            $table = array_values((array) $row)[0];
            $create = (array) DB::selectOne("SHOW CREATE TABLE `{$table}`");
            fwrite($out, "DROP TABLE IF EXISTS `{$table}`;\n".array_values($create)[1].";\n\n");

            foreach (DB::table($table)->cursor() as $record) {
                $values = array_map(fn ($v) => $v === null ? 'NULL' : $pdo->quote((string) $v), (array) $record);
                fwrite($out, "INSERT INTO `{$table}` VALUES (".implode(',', $values).");\n");
            }
            fwrite($out, "\n");
        }

        fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($out);
    }
}
