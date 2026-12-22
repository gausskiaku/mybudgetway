<?php

use App\Modules\Platform\Http\Controllers\DeployController;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/*
| Automatic deployment GitHub > HostPapa: POST /api/deploy (X-Deploy-Token),
| deploy/env.production.example, deploy/htaccess-racine and the workflows.
| The server's .env is simulated in a temporary folder; Artisan is faked so
| that config:cache never writes bootstrap/cache/config.php here.
*/

beforeEach(function () {
    $this->envDir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mbw-deploy-'.bin2hex(random_bytes(4));
    mkdir($this->envDir);
    $this->originalEnvPath = app()->environmentPath();
    app()->useEnvironmentPath($this->envDir);
    $this->token = str_repeat('t', 40);
});

afterEach(function () {
    app()->useEnvironmentPath($this->originalEnvPath);
    @unlink($this->envDir.DIRECTORY_SEPARATOR.'.env');
    @rmdir($this->envDir);
});

function deployCall(?string $token)
{
    return test()->withHeaders($token === null ? [] : ['X-Deploy-Token' => $token])->postJson('/api/deploy');
}

it('refuses a missing, short or wrong token, without touching anything', function () {
    file_put_contents($this->envDir.'/.env', "APP_ENV=production\nDEPLOY_TOKEN={$this->token}\n");
    Artisan::shouldReceive('call')->never();

    deployCall(null)->assertNotFound();
    deployCall(str_repeat('t', 31))->assertNotFound();
    deployCall(str_repeat('x', 40))->assertNotFound();
    $this->getJson('/api/deploy')->assertStatus(405);
});

it('stays closed when the .env has no token or a short one', function () {
    file_put_contents($this->envDir.'/.env', "APP_ENV=production\nDEPLOY_TOKEN=\n");
    config(['app.deploy_token' => null]);
    deployCall($this->token)->assertNotFound();

    file_put_contents($this->envDir.'/.env', "DEPLOY_TOKEN=short\n");
    deployCall('short'.str_repeat(' ', 30))->assertNotFound();
});

it('creates the .env on the very first call and answers 202', function () {
    Artisan::shouldReceive('call')->never();

    $response = deployCall($this->token)->assertStatus(202)->assertJson(['ok' => false, 'first_run' => true]);
    expect(implode(' ', $response->json('log')))->toContain('DB_PASSWORD');

    $env = file_get_contents($this->envDir.'/.env');
    expect($env)->toContain('APP_ENV=production')
        ->toContain('APP_DEBUG=false')
        ->toContain('APP_URL=https://budget.surmyway.com')
        ->toContain("DEPLOY_TOKEN={$this->token}")
        ->toMatch('/^APP_KEY=base64:[A-Za-z0-9+\/=]{44}$/m')
        ->toMatch('/^DB_PASSWORD=$/m');

    // Second call with the same token: the normal deployment runs.
    Artisan::shouldReceive('call')->times(count(DeployController::STEPS))->andReturn(0);
    Artisan::shouldReceive('output')->andReturn('');
    deployCall($this->token)->assertOk();

    // Once the .env exists, another token is refused (no takeover).
    deployCall(str_repeat('z', 40))->assertNotFound();
});

it('runs migrate, optimize:clear, config:cache and view:cache and returns a readable log', function () {
    file_put_contents($this->envDir.'/.env', "APP_ENV=production\nDEPLOY_TOKEN={$this->token}\n");
    $calls = [];
    Artisan::shouldReceive('call')->andReturnUsing(function ($command, $args) use (&$calls) {
        $calls[] = [$command, $args];

        return 0;
    });
    Artisan::shouldReceive('output')->andReturn("\e[32mINFO\e[39m Nothing to migrate.\n");

    $response = deployCall($this->token)->assertOk()->assertJson(['ok' => true]);

    expect(array_column($calls, 0))->toBe(['migrate', 'optimize:clear', 'config:cache', 'route:cache', 'view:cache'])
        ->and($calls[0][1])->toMatchArray(['--force' => true]);
    $log = implode("\n", $response->json('log'));
    expect($log)->toContain('migrate : ok - INFO Nothing to migrate.')
        ->toContain('view:cache : ok')
        ->toContain('Dossiers storage et bootstrap/cache : ok')
        ->toContain('public/storage')
        ->not->toContain("\e[");
    expect(is_dir(storage_path('framework/views')))->toBeTrue();
});

it('stops with a clear message when the migration fails (wrong database password)', function () {
    file_put_contents($this->envDir.'/.env', "DEPLOY_TOKEN={$this->token}\n");
    Artisan::shouldReceive('call')->once()->with('migrate', Mockery::any())->andThrow(new RuntimeException('Access denied for user'));

    $response = deployCall($this->token)->assertStatus(500)->assertJson(['ok' => false]);
    expect(implode(' ', $response->json('log')))->toContain('Access denied')->toContain('DB_PASSWORD');
});

it('ships a production .env template without any password', function () {
    $template = file_get_contents(base_path('deploy/env.production.example'));

    expect($template)->toMatch('/^APP_ENV=production$/m')
        ->toMatch('/^APP_DEBUG=false$/m')
        ->toMatch('/^DB_CONNECTION=mysql$/m')
        ->toMatch('/^APP_KEY=$/m')
        ->toMatch('/^DB_PASSWORD=$/m')
        ->toMatch('/^DEPLOY_TOKEN=$/m')
        ->not->toMatch('/^MAIL_PASSWORD=\S/m');
});

it('serves only the public folder from the site root', function () {
    $htaccess = file_get_contents(base_path('deploy/htaccess-racine'));

    expect($htaccess)->toContain('Options -Indexes')
        ->toContain('<FilesMatch "^\.">')
        ->toContain('RewriteRule ^(.*)$ public/$1 [L]')
        ->toContain('<IfModule !mod_rewrite.c>');
});

it('deploys only after the tests pass, without ever uploading the .env', function () {
    $tests = file_get_contents(base_path('.github/workflows/tests.yml'));
    $production = file_get_contents(base_path('.github/workflows/production.yml'));

    expect($tests)->toContain('name: Tests')->toContain('php artisan test')->toContain('workflow_dispatch');
    expect($production)->toContain('workflows: [Tests]')
        ->toContain("github.event.workflow_run.conclusion == 'success'")
        ->toContain('SamKirkland/FTP-Deploy-Action@v4.3.5')
        ->toContain('security: loose')
        ->toContain('**/.env')
        ->toContain('bootstrap/cache/*.php')
        ->toContain('X-Deploy-Token')
        ->toContain('deploy/htaccess-racine')
        // vendor goes as one zip (thousands of small files are too slow over FTP).
        ->toContain('vendor/**')
        ->toContain('deploy-vendor.php');
    // The live site is checked (token, migrations) before a single file is sent.
    expect(strpos($production, 'Contrôle avant envoi'))->toBeLessThan(strpos($production, 'SamKirkland/FTP-Deploy-Action'));
});

it('does not unpack vendor again when the server already has the packages of composer.lock', function () {
    $root = sys_get_temp_dir().'/mbw-vendor-'.uniqid();
    foreach (['public', 'deploy', 'vendor/composer'] as $d) {
        mkdir("$root/$d", 0777, true);
    }
    $token = str_repeat('t', 40);
    copy(public_path('deploy-vendor.php'), "$root/public/deploy-vendor.php");
    file_put_contents("$root/deploy/token.sha256", hash('sha256', $token));
    file_put_contents("$root/vendor/autoload.php", '<?php');
    $package = fn (string $v) => json_encode(['packages' => [['name' => 'a/b', 'version' => $v, 'dist' => ['reference' => 'abc']]]]);
    file_put_contents("$root/composer.lock", $package('1.0.0'));
    $run = fn () => (new Process([PHP_BINARY, "$root/public/deploy-vendor.php"], null, ['REQUEST_METHOD' => 'POST', 'HTTP_X_DEPLOY_TOKEN' => $token, 'XDEBUG_MODE' => 'off']))->mustRun()->getOutput();

    file_put_contents("$root/vendor/composer/installed.json", $package('1.0.0'));
    expect($run())->toContain('"ok":true')->toContain('mêmes paquets');
    file_put_contents("$root/vendor/composer/installed.json", $package('0.9.0'));
    expect($run())->toContain('"ok":false')->toContain('vendor.zip introuvable');
    file_put_contents("$root/vendor/composer/installed.json", 'broken');
    expect($run())->toContain('"ok":false');
    File::deleteDirectory($root);
});

it('unpacks only the changed packages, and puts everything back when that fails', function () {
    $root = sys_get_temp_dir().'/mbw-vendor-'.uniqid();
    $token = str_repeat('t', 40);
    $put = function (string $path, string $content) use ($root) {
        File::ensureDirectoryExists(dirname("$root/$path"));
        file_put_contents("$root/$path", $content);
    };
    $installed = fn (array $versions) => json_encode(['packages' => array_map(
        fn ($name, $v) => ['name' => $name, 'version' => $v, 'dist' => ['reference' => "ref-$v"]], array_keys($versions), $versions
    )]);
    $put('public/deploy-vendor.php', file_get_contents(public_path('deploy-vendor.php')));
    $put('deploy/token.sha256', hash('sha256', $token));

    // The server: "same" is current, "old" is out of date, "gone" is no longer used, "new" is missing.
    $put('vendor/autoload.php', 'old autoload');
    $put('vendor/composer/installed.json', $before = $installed(['a/same' => '1', 'a/old' => '1', 'a/gone' => '1']));
    $put('vendor/a/same/file.php', 'untouched');
    $put('vendor/a/old/file.php', 'v1');
    $put('vendor/a/old/dropped.php', 'v1');
    $put('vendor/a/gone/file.php', 'v1');
    $after = $installed(['a/same' => '1', 'a/old' => '2', 'a/new' => '1', 'composer/pcre' => '1']);
    $put('composer.lock', $after);

    $zipWith = function (array $files) use ($root, $put) {
        @unlink("$root/deploy/vendor.zip");
        $zip = new ZipArchive;
        $zip->open("$root/deploy/vendor.zip", ZipArchive::CREATE);
        foreach ($files as $name => $content) {
            $zip->addFromString("vendor/$name", $content);
        }
        $zip->close();
        $put('deploy/vendor.sha256', hash_file('sha256', "$root/deploy/vendor.zip"));
    };
    $files = [
        'autoload.php' => 'new autoload',
        'composer/installed.json' => $after,
        'composer/autoload_real.php' => 'new real',
        'composer/pcre/src/Preg.php' => 'pcre',
        'a/same/file.php' => 'must not be unpacked',
        'a/old/file.php' => 'v2',
        'a/new/src/file.php' => 'new',
    ];
    $run = fn () => (new Process([PHP_BINARY, "$root/public/deploy-vendor.php"], null, ['REQUEST_METHOD' => 'POST', 'HTTP_X_DEPLOY_TOKEN' => $token, 'XDEBUG_MODE' => 'off']))->mustRun()->getOutput();
    $read = fn (string $path) => @file_get_contents("$root/vendor/$path");

    // A folder where a file is expected: the move fails half-way, the old vendor comes back.
    $zipWith([...$files, 'bin/tool' => 'x']);
    $put('vendor/bin', 'a file, not a folder');
    expect($run())->toContain('"ok":false')->toContain('reste en place')
        ->and($read('autoload.php'))->toBe('old autoload')
        ->and($read('composer/installed.json'))->toBe($before)
        ->and($read('a/old/file.php'))->toBe('v1')
        ->and($read('a/old/dropped.php'))->toBe('v1')
        ->and($read('a/gone/file.php'))->toBe('v1')
        ->and(is_dir("$root/vendor/a/new"))->toBeFalse();
    unlink("$root/vendor/bin");

    $zipWith($files);
    expect($run())->toContain('"ok":true')->toContain('3 paquet(s) mis à jour, 1 retiré(s)')
        ->and($read('autoload.php'))->toBe('new autoload')
        ->and($read('composer/autoload_real.php'))->toBe('new real')
        ->and($read('composer/pcre/src/Preg.php'))->toBe('pcre')
        ->and($read('a/same/file.php'))->toBe('untouched')
        ->and($read('a/old/file.php'))->toBe('v2')
        ->and($read('a/new/src/file.php'))->toBe('new')
        ->and(is_file("$root/vendor/a/old/dropped.php"))->toBeFalse()
        ->and(is_dir("$root/vendor/a/gone"))->toBeFalse()
        ->and(is_dir("$root/vendor.new"))->toBeFalse()
        ->and(is_dir("$root/vendor.old"))->toBeFalse()
        ->and($run())->toContain('déjà à jour');
    File::deleteDirectory($root);
});

it('removes from the server the files of vendor that are not in the zip, and only them', function () {
    $root = sys_get_temp_dir().'/mbw-vendor-'.uniqid();
    $token = str_repeat('t', 40);
    $put = function (string $path, string $content) use ($root) {
        File::ensureDirectoryExists(dirname("$root/$path"));
        file_put_contents("$root/$path", $content);
    };
    $installed = json_encode(['packages' => array_map(
        fn ($name) => ['name' => $name, 'version' => '1', 'dist' => ['reference' => 'r']], ['a/b', 'a/lost']
    )]);
    $put('public/deploy-vendor.php', file_get_contents(public_path('deploy-vendor.php')));
    $put('deploy/token.sha256', hash('sha256', $token));
    $put('composer.lock', $installed);
    $put('.env', 'secret');
    $put('storage/app/private/photo.jpg', 'photo');
    $put('bootstrap/cache/packages.php', 'names a package that is gone');
    $put('vendor/autoload.php', 'old');
    $put('vendor/composer/installed.json', $installed);
    $put('vendor/a/b/src/Code.php', 'code');
    $put('vendor/a/b/tests/CodeTest.php', 'useless');
    $put('vendor/a/lost/Kept.php', 'kept');
    $zip = new ZipArchive;
    $zip->open("$root/deploy/vendor.zip", ZipArchive::CREATE);
    foreach (['autoload.php' => 'new', 'composer/installed.json' => $installed, 'a/b/src/Code.php' => 'code', 'a/lost/Kept.php' => 'kept', 'a/lost/Lost.php' => 'lost'] as $name => $content) {
        $zip->addFromString("vendor/$name", $content);
    }
    $zip->close();
    $put('deploy/vendor.sha256', hash_file('sha256', "$root/deploy/vendor.zip"));
    $run = fn () => (new Process([PHP_BINARY, "$root/public/deploy-vendor.php"], null, ['REQUEST_METHOD' => 'POST', 'HTTP_X_DEPLOY_TOKEN' => $token, 'XDEBUG_MODE' => 'off']))->mustRun()->getOutput();

    expect($run())->toContain('"ok":true')->toContain('1 fichier(s) inutile(s) supprimé(s)')
        ->and(is_dir("$root/vendor/a/b/tests"))->toBeFalse()
        ->and(file_get_contents("$root/vendor/a/b/src/Code.php"))->toBe('code')
        ->and(file_get_contents("$root/vendor/a/lost/Lost.php"))->toBe('lost')
        ->and(file_get_contents("$root/vendor/autoload.php"))->toBe('new')
        ->and(file_get_contents("$root/.env"))->toBe('secret')
        ->and(is_file("$root/storage/app/private/photo.jpg"))->toBeTrue()
        ->and(is_file("$root/bootstrap/cache/packages.php"))->toBeFalse();
    unlink("$root/vendor/.deploy-zip.sha256");
    expect($run())->toContain('mêmes paquets');
    File::deleteDirectory($root);
});

it('prunes only the useless files of the libraries', function () {
    $vendor = sys_get_temp_dir().'/mbw-prune-'.uniqid();
    $keep = ['composer/installed.json', 'composer/LICENSE', 'a/b/LICENSE.md', 'a/b/src/Test/Constraint.php', 'a/b/src/docs/Real.php',
        'nesbot/carbon/src/Carbon/Lang/fr.php', 'nesbot/carbon/src/Carbon/Lang/en_CA.php'];
    $drop = ['a/b/README.md', 'a/b/composer.json', 'a/b/tests/ATest.php', 'a/b/docs/index.html', 'nesbot/carbon/src/Carbon/Lang/de.php'];
    foreach ([...$keep, ...$drop] as $path) {
        File::ensureDirectoryExists(dirname("$vendor/$path"));
        file_put_contents("$vendor/$path", 'x');
    }
    (new Process([PHP_BINARY, base_path('scripts/prune-vendor.php'), $vendor], null, ['XDEBUG_MODE' => 'off']))->mustRun();

    $left = array_map(fn ($f) => str_replace('\\', '/', $f->getRelativePathname()), File::allFiles($vendor));
    sort($left);
    sort($keep);
    expect($left)->toBe($keep)->and(is_dir("$vendor/a/b/tests"))->toBeFalse();
    File::deleteDirectory($vendor);
});

it('keeps the vendor unpacker closed without the token hash written by GitHub', function () {
    expect(is_file(base_path('deploy/token.sha256')))->toBeFalse();

    $run = fn (array $env) => (new Process([PHP_BINARY, public_path('deploy-vendor.php')], null, $env + ['XDEBUG_MODE' => 'off']))->mustRun()->getOutput();

    expect($run(['REQUEST_METHOD' => 'POST', 'HTTP_X_DEPLOY_TOKEN' => str_repeat('a', 40)]))->toBe('')
        ->and($run(['REQUEST_METHOD' => 'GET', 'HTTP_X_DEPLOY_TOKEN' => str_repeat('a', 40)]))->toBe('')
        ->and(file_get_contents(base_path('.gitignore')))->toContain('/deploy/token.sha256');
});

it('serves the administration under ADMIN_PATH (root in production)', function () {
    expect(route('admin.dashboard', [], false))->toBe('/'.config('app.admin_path'))
        ->and(file_get_contents(base_path('deploy/env.production.example')))->toMatch('/^ADMIN_PATH=root$/m');
});
