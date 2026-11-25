<?php

use App\Console\Commands\DeployCheck;
use App\Modules\Identity\Models\User;
use App\Modules\Platform\Http\Controllers\InstallController;
use Illuminate\Console\Scheduling\Schedule;

/*
| Round 4: shared-hosting deployment (HostPapa cPanel).
*/

afterEach(function () {
    @unlink(InstallController::lockPath());
});

it('checks the server: PHP, extensions, folders, database, key, HTTPS, cron', function () {
    $rows = collect(app(DeployCheck::class)->checks());
    expect($rows->pluck(1))->toContain('PHP version', 'Database connection', 'APP_KEY', 'HTTPS', 'Cron (scheduler)', 'PHP extension pdo_mysql', 'Writable: storage/logs');

    config(['app.url' => 'http://budget.example.test']);
    $this->artisan('app:deploy-check')->assertFailed();   // no HTTPS = must fix
    config(['app.url' => 'https://budget.example.test', 'session.secure' => true]);
    expect(collect(app(DeployCheck::class)->checks())->firstWhere(1, 'HTTPS')[0])->toBe('ok');
});

it('processes the queue and the scheduler from a single cron line', function () {
    $events = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command ?? $e->description);
    expect($events->filter(fn ($c) => str_contains((string) $c, 'queue:work') && str_contains((string) $c, '--stop-when-empty'))->count())->toBe(1)
        ->and($events->filter(fn ($c) => str_contains((string) $c, 'mybudgetway:recurring'))->count())->toBe(1)
        ->and($events->filter(fn ($c) => str_contains((string) $c, 'mybudgetway:autopay'))->count())->toBe(1)
        ->and($events->filter(fn ($c) => str_contains((string) $c, 'mybudgetway:rates'))->count())->toBe(1);
});

it('keeps the one-time installer closed without the right token', function () {
    config(['app.install_token' => null]);
    $this->get('/install/'.str_repeat('a', 40))->assertNotFound();

    config(['app.install_token' => str_repeat('b', 40)]);
    $this->get('/install/'.str_repeat('a', 40))->assertNotFound();
    $this->get('/install/short')->assertNotFound();
    $this->get('/install/'.str_repeat('b', 40))->assertOk()->assertSee('data-testid="installer"', false);
});

it('creates the tables and the first admin, then disables itself', function () {
    $token = str_repeat('Z9', 20);
    config(['app.install_token' => $token]);

    $this->post("/install/{$token}/migrate")->assertRedirect();
    $this->post("/install/{$token}/admin", ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    $this->post("/install/{$token}/admin", ['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'a-long-pass-2026', 'password_confirmation' => 'a-long-pass-2026'])
        ->assertRedirect(route('login'));

    $admin = User::query()->where('email', 'owner@example.test')->sole();
    expect($admin->isPlatformAdmin())->toBeTrue()->and($admin->hasVerifiedEmail())->toBeTrue()
        ->and(is_file(InstallController::lockPath()))->toBeTrue();
    $this->get("/install/{$token}")->assertNotFound();
    $this->post("/install/{$token}/admin", ['name' => 'X', 'email' => 'x@example.test', 'password' => 'a-long-pass-2026', 'password_confirmation' => 'a-long-pass-2026'])->assertNotFound();
});

it('ships a documented production .env template and safe deployment files', function () {
    $env = file_get_contents(base_path('.env.production.example'));
    foreach (['APP_ENV=production', 'APP_DEBUG=false', 'APP_URL=https://budget.surmyway.com', 'SESSION_SECURE_COOKIE=true', 'QUEUE_CONNECTION=database', 'INSTALL_TOKEN=', 'APP_KEY='] as $line) {
        expect($env)->toContain($line);
    }
    expect($env)->not->toMatch('/APP_KEY=base64:/');

    expect(file_get_contents(base_path('.htaccess')))->toContain('Require all denied');
    expect(file_get_contents(base_path('deploy/sous-dossier/index.php')))->toContain('usePublicPath');

    $build = file_get_contents(base_path('scripts/build-release.ps1'));
    expect($build)->toContain('--no-dev --optimize-autoloader')->toContain('git archive')->toContain("'tests'")->toContain('context.txt');
    expect(file_get_contents(base_path('docs/deploiement-hostpapa.md')))->toContain('budget.surmyway.com')->toContain('schedule:run');
});
