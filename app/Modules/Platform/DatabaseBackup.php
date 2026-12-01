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
        $closed = $zip->close();
        @unlink($sqlPath);
        if (! $closed) {
            @unlink($zipPath);
            throw new RuntimeException('Cannot write the archive.');
        }

        return $zipPath;
    }

    public function dump(string $path): void
    {
        $pdo = DB::connection()->getPdo();
        $out = fopen($path, 'w');
        if ($out === false) {
            throw new RuntimeException('Cannot write the database dump.');
        }
        // Amounts and their totals from the same instant, even if someone is typing.
        $snapshot = DB::transactionLevel() === 0 && DB::statement('START TRANSACTION WITH CONSISTENT SNAPSHOT');
        fwrite($out, '-- Database backup '.now()->toIso8601String()."\nSET NAMES utf8mb4;\nSET SESSION sql_mode='NO_AUTO_VALUE_ON_ZERO';\nSET FOREIGN_KEY_CHECKS=0;\n\n");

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
        $written = fflush($out);
        fclose($out);
        if ($snapshot) {
            DB::statement('COMMIT');
        }
        if (! $written) {
            throw new RuntimeException('Cannot write the database dump.');
        }
    }
}
