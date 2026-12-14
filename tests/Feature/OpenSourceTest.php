<?php

use App\Modules\Identity\Models\User;
use App\Modules\Platform\OpenSourceStats;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/*
| Open source: the landing page invites people to run their own copy, and the
| admin sees GitHub's own counters. Nothing is collected from home installs.
*/

beforeEach(function () {
    config(['app.repository_url' => 'https://github.com/example/mybudgetway']);
});

it('shows how to run your own copy on the landing page, in both languages', function () {
    $this->get('/?lang=fr')->assertOk()
        ->assertSee('data-testid="landing-open-source"', false)
        ->assertSee('Vous préférez garder vos chiffres à la maison ?')
        ->assertSee('git clone https://github.com/example/mybudgetway')
        ->assertSee('docker compose up -d')
        ->assertSee('Je peux l’installer chez moi ?')
        ->assertSee('data-testid="footer-source"', false);
    $this->get('/?lang=en')->assertOk()->assertSee('Rather keep your numbers at home?');
});

it('hides the open source section when no repository is set', function () {
    config(['app.repository_url' => '']);
    $this->get('/')->assertOk()->assertDontSee('data-testid="landing-open-source"', false)->assertDontSee('data-testid="footer-source"', false);
});

it('stays off in the admin until it is switched on', function () {
    Http::fake();
    $admin = User::factory()->platformAdmin()->create(['locale' => 'fr']);
    $this->actingAs($admin)->get(route('admin.statistics'))->assertOk()->assertDontSee('data-testid="stats-open-source"', false);
    Http::assertNothingSent();
});

it('shows stars, downloads, copies and visits from GitHub, and keeps the days GitHub forgets', function () {
    config(['services.github_stats.token' => 'test-token-not-real']);
    Http::fake([
        'api.github.com/repos/example/mybudgetway' => Http::response(['stargazers_count' => 42, 'forks_count' => 7, 'subscribers_count' => 3]),
        'api.github.com/repos/example/mybudgetway/releases*' => Http::response([
            ['tag_name' => 'v1.2.0', 'assets' => [['download_count' => 100], ['download_count' => 23]]],
            ['tag_name' => 'v1.1.0', 'assets' => [['download_count' => 10]]],
        ]),
        'api.github.com/repos/example/mybudgetway/traffic/clones' => Http::response(['count' => 9, 'uniques' => 4, 'clones' => [
            ['timestamp' => '2026-12-01T00:00:00Z', 'count' => 5], ['timestamp' => '2026-12-02T00:00:00Z', 'count' => 4]]]),
        'api.github.com/repos/example/mybudgetway/traffic/views' => Http::response(['count' => 30, 'uniques' => 12, 'views' => [
            ['timestamp' => '2026-12-01T00:00:00Z', 'count' => 30]]]),
    ]);
    // Two older days GitHub no longer returns, kept from earlier reads.
    Cache::forever(OpenSourceStats::HISTORY_KEY, ['2026-11-15' => ['clones' => 6, 'views' => 50]]);

    $stats = app(OpenSourceStats::class)->get();
    expect($stats['ok'])->toBeTrue()
        ->and($stats['stars'])->toBe(42)
        ->and($stats['downloads'])->toBe(133)
        ->and($stats['latest'])->toBe('v1.2.0')
        ->and($stats['traffic'])->toMatchArray(['clones' => 15, 'cloners_14d' => 4, 'views' => 80, 'visitors_14d' => 12, 'since' => '2026-11-15']);
    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer test-token-not-real'));

    $admin = User::factory()->platformAdmin()->create(['locale' => 'fr']);
    $this->actingAs($admin)->get(route('admin.statistics'))->assertOk()
        ->assertSee('data-testid="stats-open-source"', false)
        ->assertSee('Téléchargements')->assertSee('133')->assertSee('v1.2.0')
        ->assertSee('Les installations faites chez les gens ne nous envoient rien.');
});

it('shows public numbers without a token, and says when GitHub does not answer', function () {
    config(['services.github_stats.enabled' => true]);
    Http::fake(['api.github.com/*' => Http::response([], 500)]);
    $admin = User::factory()->platformAdmin()->create(['locale' => 'fr']);
    $this->actingAs($admin)->get(route('admin.statistics'))->assertOk()->assertSee('GitHub ne répond pas pour l’instant.');
    Http::assertNotSent(fn ($request) => str_contains($request->url(), '/traffic/'));
});
