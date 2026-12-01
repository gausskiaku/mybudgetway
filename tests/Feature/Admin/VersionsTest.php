<?php

use App\Modules\Identity\Models\User;
use App\Modules\Platform\Http\Controllers\DeployController;
use App\Modules\Platform\Versions;
use App\Modules\Shared\Support\Installed;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->sha = str_repeat('a', 40);
    $this->versions = new class extends Versions
    {
        public ?string $sha = null;

        public function commit(): ?string
        {
            return $this->sha;
        }
    };
    $this->versions->sha = $this->sha;
    app()->instance(Versions::class, $this->versions);
});

it('shows the live version, the news and the history to admins only', function () {
    $this->versions->record(true, true, 6, null);
    $this->versions->sha = str_repeat('b', 40);
    $this->versions->record(false, false, 0, 'migrate');

    $this->get('/admin/versions')->assertRedirect();
    $this->actingAs(User::factory()->create())->get(route('admin.versions'))->assertNotFound();
    foreach (['fr', 'en'] as $locale) {
        $admin = User::factory()->platformAdmin()->create(['locale' => $locale]);
        $html = $this->actingAs($admin)->get(route('admin.versions'))->assertOk()->getContent();
        expect($html)->toContain('1.4.0')->toContain('1.0.0')->toContain('/commit/'.str_repeat('b', 40))
            ->toContain(__('admin.versions.failed_at', ['step' => 'migrate'], $locale))->toContain(__('admin.versions.backup_failed', [], $locale))
            ->toContain(trans_choice('admin.versions.migrations', 6, ['count' => 6], $locale))->toContain('data-admin-menu="admin.versions"')
            ->toContain(__('admin.versions.up_to_date', [], $locale))->not->toContain('admin.versions.title');
    }
});

it('counts the migrations that did not run', function () {
    DB::table('migrations')->where('migration', '2026_12_01_000700_create_deployments_table')->delete();
    expect($this->versions->pendingMigrations())->toBe(1);
    $this->actingAs(User::factory()->platformAdmin()->create())->get(route('admin.versions'))->assertSee(trans_choice('admin.versions.pending', 1, ['count' => 1]));
});

it('opens without the table, and without version.txt', function () {
    $this->versions->sha = null;
    // Never DDL here: MySQL would commit the transaction of the test.
    (new ReflectionProperty(Installed::class, 'cache'))->setValue(null, ['deployments' => false]);
    $this->actingAs(User::factory()->platformAdmin()->create())->get(route('admin.versions'))->assertOk()->assertSee('data-testid="version-history"', false);
    Installed::forget();
});

it('keeps one row per commit and never adds one for the check before the upload', function () {
    $this->versions->record(true, true, 2, null);
    $this->versions->record(true, true, 0, null);
    expect(DB::table('deployments')->count())->toBe(1)->and((int) DB::table('deployments')->value('migrations'))->toBe(2);
    $this->versions->sha = str_repeat('c', 40);
    $this->versions->record(true, true, 0, null);
    expect(DB::table('deployments')->count())->toBe(2);
});

it('records what a deployment did, even a failed migration', function (bool $works) {
    $dir = sys_get_temp_dir().'/mbw-versions-'.bin2hex(random_bytes(4));
    mkdir($dir);
    $original = app()->environmentPath();
    app()->useEnvironmentPath($dir);
    file_put_contents($dir.'/.env', 'DEPLOY_TOKEN='.str_repeat('t', 40)."\n");
    Artisan::shouldReceive('output')->andReturn('');
    $works ? Artisan::shouldReceive('call')->times(count(DeployController::STEPS))->andReturn(0)
        : Artisan::shouldReceive('call')->once()->andThrow(new RuntimeException('secret detail'));
    try {
        $this->withHeaders(['X-Deploy-Token' => str_repeat('t', 40)])->postJson('/api/deploy')->assertStatus($works ? 200 : 500);
    } finally {
        app()->useEnvironmentPath($original);
        @unlink($dir.'/.env');
        @rmdir($dir);
    }
    $row = DB::table('deployments')->sole();
    expect((bool) $row->ok)->toBe($works)->and($row->failed_step)->toBe($works ? null : 'migrate')
        ->and($row->commit)->toBe($this->sha)->and(json_encode($row))->not->toContain('secret');
})->with([true, false]);

it('lists the versions from the newest to the oldest, in both languages', function () {
    $list = (new Versions)->releases();
    $numbers = array_column($list, 'version');
    $sorted = $numbers;
    usort($sorted, fn ($a, $b) => version_compare($b, $a));
    expect($numbers)->toBe($sorted)->and(count(array_unique($numbers)))->toBe(count($numbers));
    foreach ($list as $r) {
        expect(count($r['fr']))->toBe(count($r['en']))->toBeGreaterThan(0);
    }
});

it('shows the hours in the time zone of the admin', function () {
    $this->versions->record(true, true, 0, null);
    DB::table('deployments')->update(['deployed_at' => '2026-12-01 03:20:00']);
    $admin = User::factory()->platformAdmin()->create(['locale' => 'en', 'timezone' => 'America/Toronto']);
    $this->actingAs($admin)->get(route('admin.versions'))->assertSee('Nov 30, 2026 22:20');
});
