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
