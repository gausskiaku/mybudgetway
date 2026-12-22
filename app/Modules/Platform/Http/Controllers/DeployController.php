<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\DatabaseBackup;
use App\Modules\Platform\Versions;
use Dotenv\Dotenv;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Last step of the automatic deployment to HostPapa (no terminal there):
 * GitHub uploads the files by FTPS, then calls POST /api/deploy with the
 * secret X-Deploy-Token header. This creates the runtime folders, migrates
 * the database and rebuilds the caches, and answers with a readable log.
 *
 * Very first call (no .env on the server yet): the .env is created from
 * deploy/env.production.example with a fresh APP_KEY and the received token,
 * and the answer is 202: the owner then writes DB_PASSWORD in it and runs the
 * deployment again.
 *
 * The token and the database settings are read from the .env file itself, so
 * a change made in the File Manager counts at once, even with a cached config.
 */
class DeployController extends Controller
{
    public const MIN_TOKEN_LENGTH = 32;

    /** @var list<array{0: string, 1: array<string, mixed>}> */
    public const STEPS = [
        ['migrate', ['--force' => true]],
        ['optimize:clear', []],
        ['config:cache', []],
        ['route:cache', []],
        ['view:cache', []],
    ];

    /**
     * The database as it was before the migrations: an encrypted zip (password:
     * the deploy token), the last three are kept in storage/app/private/backups.
     */
    private function backup(string $password): string
    {
        try {
            if (! Schema::hasTable('migrations')) {
                return 'Sauvegarde : rien à sauvegarder (base vide)';
            }
            $file = app(DatabaseBackup::class)->create($password);
            if (! is_file($file) || filesize($file) === 0) {
                throw new \RuntimeException('archive vide');
            }
            $all = glob(dirname($file).'/mybudgetway-backup-*.zip') ?: [];
            sort($all);
            array_map('unlink', array_slice($all, 0, -3));

            return 'Sauvegarde avant migration : ok ('.basename($file).', '.(int) ceil(filesize($file) / 1024).' Ko)';
        } catch (\Throwable $e) {
            return 'Attention : sauvegarde avant migration impossible ('.Str::limit($e->getMessage(), 120).').';
        }
    }

    public function __invoke(Request $request): JsonResponse
    {
        $given = (string) $request->header('X-Deploy-Token');
        if (strlen($given) < self::MIN_TOKEN_LENGTH) {
            abort(404);
        }
        @set_time_limit(300);

        $envPath = app()->environmentFilePath();
        if (! is_file($envPath)) {
            return $this->firstRun($envPath, $given);
        }

        $env = $this->readEnv($envPath);
        $expected = (string) ($env['DEPLOY_TOKEN'] ?? config('app.deploy_token'));
        if (strlen($expected) < self::MIN_TOKEN_LENGTH || ! hash_equals($expected, $given)) {
            abort(404);
        }

        $log = [];
        foreach (['app/public', 'app/private', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs'] as $dir) {
            if (! is_dir(storage_path($dir)) && ! @mkdir(storage_path($dir), 0755, true)) {
                $log[] = "!! Dossier storage/$dir impossible à créer.";
            }
        }
        if (! is_dir(base_path('bootstrap/cache')) && ! @mkdir(base_path('bootstrap/cache'), 0755, true)) {
            $log[] = '!! Dossier bootstrap/cache impossible à créer.';
        }
        $log[] = 'Dossiers storage et bootstrap/cache : ok';

        $link = public_path('storage');
        if (is_link($link) || file_exists($link)) {
            $log[] = 'Lien public/storage : déjà présent';
        } else {
            $log[] = @symlink(storage_path('app/public'), $link)
                ? 'Lien public/storage : créé'
                : 'Attention : lien public/storage impossible (le logo et les images envoyés ne seront pas visibles).';
        }

        $this->useDatabaseSettingsFrom($env);
        $versions = app(Versions::class);
        $log[] = $backup = $this->backup($expected);
        $backupOk = ! str_starts_with($backup, 'Attention');
        $before = $versions->migrationCount();
        $failedStep = null;
        // Admin > System: clearing the cache must not look like a cron that never ran.
        $lastRun = rescue(fn () => Cache::get('scheduler.last_run'), null, false);

        foreach (self::STEPS as [$command, $args]) {
            try {
                $code = Artisan::call($command, $args + ['--no-interaction' => true]);
                $log[] = "$command : ".($code === 0 ? 'ok' : "code $code").$this->tail(Artisan::output());
                if ($code !== 0 && $command === 'migrate') {
                    $versions->record(false, $backupOk, max(0, $versions->migrationCount() - $before), $command);

                    return $this->answer(false, $log, 500);
                }
            } catch (\Throwable $e) {
                $log[] = "!! $command : ".Str::limit($e->getMessage(), 400);
                $failedStep ??= $command;
                if ($command === 'migrate') {
                    $log[] = 'Vérifiez DB_DATABASE, DB_USERNAME et DB_PASSWORD dans le fichier .env du site, puis relancez la mise en ligne.';
                    $versions->record(false, $backupOk, max(0, $versions->migrationCount() - $before), $command);

                    return $this->answer(false, $log, 500);
                }
            }
        }

        if ($lastRun) {
            rescue(fn () => Cache::add('scheduler.last_run', $lastRun), null, false);
        }

        $failed = collect($log)->contains(fn ($line) => str_starts_with($line, '!!'));

        $versions->record(! $failed, $backupOk, max(0, $versions->migrationCount() - $before), $failed ? ($failedStep ?? 'files') : null);

        return $this->answer(! $failed, $log, $failed ? 500 : 200);
    }

    private function firstRun(string $envPath, string $token): JsonResponse
    {
        $template = base_path('deploy/env.production.example');
        if (! is_file($template)) {
            abort(404);
        }

        $content = (string) file_get_contents($template);
        $content = preg_replace('/^APP_KEY=.*$/m', 'APP_KEY=base64:'.base64_encode(random_bytes(32)), $content);
        $content = preg_match('/^DEPLOY_TOKEN=/m', $content)
            ? preg_replace('/^DEPLOY_TOKEN=.*$/m', 'DEPLOY_TOKEN='.$token, $content)
            : rtrim($content)."\n\nDEPLOY_TOKEN=".$token."\n";

        if (@file_put_contents($envPath, $content) === false) {
            return $this->answer(false, ['!! Impossible de créer le fichier .env (droits du dossier du site).'], 500);
        }
        @chmod($envPath, 0600);

        return new JsonResponse(['ok' => false, 'first_run' => true, 'log' => [
            'Premier envoi : fichier .env créé, avec une clé de site neuve (APP_KEY) et le jeton de mise en ligne.',
            'À faire : cPanel > Gestionnaire de fichiers > public_html/budget.surmyway.com/.env (cochez « Afficher les fichiers cachés »).',
            'Écrivez le mot de passe de la base après DB_PASSWORD= (et vérifiez DB_DATABASE et DB_USERNAME), enregistrez,',
            'puis relancez la mise en ligne : GitHub > Actions > Production > Run workflow.',
        ]], 202);
    }

    /**
     * @return array<string, string|null>
     */
    private function readEnv(string $path): array
    {
        try {
            return Dotenv::parse((string) file_get_contents($path));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * With a cached config, a password just written in .env would be ignored
     * until the cache is rebuilt, which happens after the migration: use the
     * values of the file for this run.
     *
     * @param  array<string, string|null>  $env
     */
    private function useDatabaseSettingsFrom(array $env): void
    {
        if (! app()->configurationIsCached()) {
            return;
        }
        $connection = (string) config('database.default');
        $map = ['DB_HOST' => 'host', 'DB_PORT' => 'port', 'DB_DATABASE' => 'database', 'DB_USERNAME' => 'username', 'DB_PASSWORD' => 'password'];
        foreach ($map as $key => $setting) {
            if (array_key_exists($key, $env)) {
                config(["database.connections.$connection.$setting" => $env[$key]]);
            }
        }
        DB::purge($connection);
    }

    /**
     * @param  list<string>  $log
     */
    private function answer(bool $ok, array $log, int $status): JsonResponse
    {
        return new JsonResponse(['ok' => $ok, 'log' => $log], $status);
    }

    private function tail(string $output): string
    {
        $output = trim((string) preg_replace('/\e\[[\d;]*m/', '', $output));

        return $output === '' ? '' : ' - '.Str::limit((string) preg_replace('/\s+/', ' ', $output), 300);
    }
}
