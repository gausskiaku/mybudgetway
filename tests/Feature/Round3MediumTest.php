<?php

use App\Modules\Identity\Models\User;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Scenarios\Models\ScenarioChange;
use App\Modules\Workspaces\Services\WorkspaceService;
use Carbon\CarbonImmutable;

/*
| Round 3, findings 11, 13, 14, 23, 24. Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-24 22:30:00')); // UTC
});

it('finding 11: the activity log reads as sentences, in the viewer\'s language and time zone, grouped by day', function () {
    $owner = User::factory()->create(['name' => 'Ines', 'locale' => 'fr', 'timezone' => 'America/Toronto']);
    $lea = User::factory()->create(['name' => 'Lea']);
    $ws = workspaceFor($owner, ['start_month' => '2026-11-01']);
    addMember($ws, 'member', $lea);
    $groceries = makeCategory($ws, 'Épicerie');

    $this->actingAs($lea);
    planLine($ws, $groceries, '2026-12', '400');
    planLine($ws, $groceries, '2026-12', '450');
    planLine($ws, $groceries, '2026-12', '500');

    $html = $this->actingAs($owner)->get(route('workspace.activity', $ws))->assertOk()->getContent();
    expect($html)->toContain('Lea a modifié le plan de décembre 2026 pour Épicerie')
        ->toContain('×')                       // consecutive changes merged
        ->toContain('17:30')                   // 22:30 UTC shown in Toronto time
        ->toContain('Aujourd’hui')
        ->not->toContain('planentry.created')
        ->not->toContain('400,00')->not->toContain('400.00'); // still no amounts

    // Filters by member and type.
    $this->actingAs($owner)->get(route('workspace.activity', [$ws, 'member' => $owner->public_id]))->assertDontSee('Lea a modifié');
    $this->actingAs($owner)->get(route('workspace.activity', [$ws, 'type' => 'transactions']))->assertDontSee('Lea a modifié');
    $this->actingAs($owner)->get(route('workspace.activity', [$ws, 'type' => 'plan']))->assertSee('Lea a modifié');
});

it('finding 11: the browser time zone becomes the user\'s default', function () {
    $user = User::factory()->create(['timezone' => null]);
    workspaceFor($user);
    $this->actingAs($user)->withUnencryptedCookie('tz', 'Europe/Paris')->get(route('settings'))->assertOk();
    expect($user->fresh()->timezone)->toBe('Europe/Paris');

    $other = User::factory()->create(['timezone' => null]);
    $this->actingAs($other)->withUnencryptedCookie('tz', 'Not/AZone')->get(route('settings'));
    expect($other->fresh()->timezone)->toBeNull();
});

it('finding 13: the simulation shows one card per month on phones', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['start_month' => '2026-11-01']);
    $salary = makeIncomeSource($ws);
    planLine($ws, $salary, '2026-12', '2800');
    $scenario = makeFor($ws, Scenario::class, ['name' => 'Raise', 'start_month' => '2026-12-01', 'horizon_months' => 6, 'status' => 'draft']);
    makeFor($ws, ScenarioChange::class, ['scenario_id' => $scenario->id, 'target_type' => 'income_source', 'target_id' => $salary->id, 'mode' => 'percent', 'amount' => '5', 'start_month' => '2026-12-01', 'one_time' => false]);

    $this->actingAs($owner)->get(route('workspace.whatif.show', [$ws, $scenario]))->assertOk()
        ->assertSee('data-testid="scenario-month-cards"', false)
        ->assertSee('hidden overflow-x-auto sm:block', false);
});

it('finding 14: import templates use this space\'s categories, members and months', function () {
    $owner = User::factory()->create(['name' => 'Camille', 'locale' => 'en']);
    $ws = app(WorkspaceService::class)->create($owner, ['name' => 'Home', 'type' => 'household', 'start_month' => '2026-11-01']);

    $csv = $this->actingAs($owner)->get(route('workspace.import.template', [$ws, 'kind' => 'actual']))->streamedContent();
    expect($csv)->toContain('2026-11')->toContain('Housing')->toContain('Camille')
        ->not->toContain('2026-01')->not->toContain('Alex');

    $owner->update(['locale' => 'fr']);
    $csv = $this->actingAs($owner)->get(route('workspace.import.template', [$ws, 'kind' => 'plan']))->streamedContent();
    expect($csv)->toContain('Logement');
});

it('finding 23: the chosen language survives logging out', function () {
    $user = User::factory()->create(['locale' => 'en']);
    $this->post(route('locale.switch', 'fr'));
    $cookie = collect($this->get('/login')->headers->getCookies())->first(fn ($c) => $c->getName() === 'locale');
    expect($cookie)->not->toBeNull()->and($cookie->getExpiresTime())->toBeGreaterThan(time() + 300 * 86400);

    // A new session (after logout) with only the cookie: French.
    $this->flushSession();
    $this->withCookie('locale', 'fr')->withHeader('Accept-Language', 'en')->get('/login')->assertSee('<html lang="fr"', false);
});

it('finding 24: repeated plan changes appear once on the overview, with a count', function () {
    $owner = User::factory()->create(['name' => 'Noah', 'locale' => 'en']);
    $ws = workspaceFor($owner, ['start_month' => '2026-11-01']);
    $food = makeCategory($ws, 'Groceries');
    $this->actingAs($owner);
    foreach (['400', '420', '450'] as $amount) {
        planLine($ws, $food, '2026-12', $amount);
    }

    $html = $this->actingAs($owner)->get(route('workspace.dashboard', $ws))->getContent();
    expect(substr_count($html, 'Noah changed the December 2026 plan for Groceries'))->toBe(1)
        ->and($html)->toContain('×3');
});
