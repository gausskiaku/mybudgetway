<?php

use App\Modules\Identity\Models\User;
use App\Modules\Platform\Http\Controllers\DeployController;
use App\Modules\Platform\Versions;
use App\Modules\Shared\Support\Installed;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->sha = str_repeat('a', 40);
    $this->versions = new class extends Versions
    {
        public ?string $sha = null;

        public array $titles = [];

        protected function changes(): array
        {
            return $this->titles;
        }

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

it('gives each deployment the next number and the titles of its commits, and lets a written version take over', function () {
    $go = function (string $letter, array $titles, bool $ok = true) {
        $this->versions->sha = str_repeat($letter, 40);
        $this->versions->titles = $titles;
        $this->versions->record($ok, true, 0, $ok ? null : 'migrate');

        return $this->versions->current();
    };
    expect($go('1', ['First']))->toBe('1.4.0')
        ->and($go('2', ['Dates <b>centrées</b>']))->toBe('1.4.1')
        ->and($go('2', []))->toBe('1.4.1') // the check before the next upload changes nothing
        ->and($go('3', ['Broken'], false))->toBe('1.4.2')
        ->and($go('3', [], true))->toBe('1.4.2') // same commit, repaired
        ->and($go('4', ['Fourth']))->toBe('1.4.3');
    DB::table('deployments')->where('version', '1.4.3')->update(['version' => '1.4.9']);
    expect($go('5', ['Tenth']))->toBe('1.4.10');

    $news = array_column($this->versions->news(), 'version');
    expect($news[0])->toBe('1.4.10')->and($news[1])->toBe('1.4.9')->and($news)->toContain('1.4.2')->toContain('1.4.0')
        ->and(count(array_unique($news)))->toBe(count($news));
    $html = $this->actingAs(User::factory()->platformAdmin()->create())->get(route('admin.versions'))->assertOk()->getContent();
    expect($html)->toContain('Dates &lt;b&gt;centrées&lt;/b&gt;')->not->toContain('<b>centrées')->and(substr_count($html, 'bg-accent/15 px-2 py-0.5'))->toBe(1);

    // A higher number written by hand.
    DB::table('deployments')->update(['version' => '1.3.9']);
    expect($go('6', []))->toBe('1.4.0');
});

it('does not show a failed deployment among the news', function () {
    $this->versions->record(true, true, 0, null);
    $this->versions->sha = str_repeat('e', 40);
    $this->versions->titles = ['Never arrived'];
    $this->versions->record(false, true, 0, 'migrate');
    expect(array_column($this->versions->news(), 'version'))->not->toContain('1.4.1');
});

it('turns commit titles into safe JSON', function () {
    $process = new Process([PHP_BINARY, base_path('scripts/release-notes.php')], null, ['XDEBUG_MODE' => 'off'],
        "Été : \"x\" & $(id)\n\nMême\nMême\n".str_repeat('long', 100)."\n".implode("\n", range(1, 40)));
    $titles = json_decode($process->mustRun()->getOutput(), true);
    expect($titles)->toHaveCount(20)->and($titles[0])->toBe('Été : "x" & $(id)')->and($titles[1])->toBe('Même')->and(mb_strlen($titles[2]))->toBe(160);
});
