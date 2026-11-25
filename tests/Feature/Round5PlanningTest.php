<?php

use App\Modules\Engine\GoalMath;
use App\Modules\Goals\Models\Goal;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\PlannerInsights;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\DefaultCategories;
use App\Modules\Planning\Services\LineCatalogue;
use Carbon\CarbonImmutable;

/*
| Round 5 (user test round 3): catalogue duplicates and pre-checks (#1),
| emergency fund of 0 (#2), yearly lines and provisions (#3, #5 in Planning),
| recurring cards and tabs (#8). Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Camille', 'locale' => 'fr']);
    $this->ws = workspaceFor($this->owner, ['type' => 'personal', 'start_month' => '2026-11-01']);
    // The suggested categories of a new workspace (Logement, Épicerie…).
    app(DefaultCategories::class)->createFor($this->ws->id, 'fr');
});

it('#1 pre-checks nothing when the plan already has lines and flags probable duplicates', function () {
    // Brand-new empty plan: common lines may be pre-checked.
    $this->actingAs($this->owner)->get(route('workspace.planning.catalogue', $this->ws))->assertOk()
        ->assertDontSee('data-testid="catalogue-no-precheck"', false)
        // "Rent" is probably the default "Logement" line: hint shown, not pre-checked.
        ->assertSee('Probablement déjà dans votre plan : Logement')
        ->assertSee('data-testid="probable-rent"', false);

    $housing = Category::query()->where('system_key', 'housing')->sole();
    planLine($this->ws, $housing, '2026-11', '1100');
    $html = $this->get(route('workspace.planning.catalogue', $this->ws))->assertOk()
        ->assertSee('data-testid="catalogue-no-precheck"', false)->getContent();
    // Nothing is checked in advance any more.
    expect($html)->not->toContain('{ on: true }');
});

it('#1 matches a renamed category through the FR/EN synonyms', function () {
    makeCategory($this->ws, 'Mon électricité');
    $this->actingAs($this->owner)->get(route('workspace.planning.catalogue', $this->ws))
        ->assertSee('data-testid="probable-electricity"', false);
    expect(LineCatalogue::probableMatch('pets', [(object) ['system_key' => null, 'name' => 'Vétérinaire du chien']]))->toBe('Vétérinaire du chien')
        ->and(LineCatalogue::probableMatch('pets', [(object) ['system_key' => null, 'name' => 'Courses']]))->toBeNull();
});

it('#1 typing an amount checks the line, and checked lines without amount are not created unless confirmed', function () {
    $html = $this->actingAs($this->owner)->get(route('workspace.planning.catalogue', $this->ws))->getContent();
    expect($html)->toContain('x-on:input="on = $event.target.value.trim() !== \'\'"')
        ->toContain('data-testid="empty-lines-confirm"')->toContain('name="empty_lines" value="skip"');

    $payload = ['month' => '2026-11', 'items' => [
        'pets' => ['on' => '1', 'name' => 'Animaux'],                    // no amount
        'parking' => ['on' => '1', 'name' => 'Stationnement', 'amount' => '40'],
    ]];
    $this->post(route('workspace.planning.catalogue.store', $this->ws), $payload)->assertSessionHas('toast', fn ($t) => str_contains($t, '1 ligne sans montant'));
    expect(Category::query()->where('name', 'Animaux')->exists())->toBeFalse()
        ->and(Category::query()->where('name', 'Stationnement')->exists())->toBeTrue();

    $this->post(route('workspace.planning.catalogue.store', $this->ws), $payload + ['empty_lines' => 'create']);
    expect(Category::query()->where('name', 'Animaux')->exists())->toBeTrue();
});

it('#2 never pre-checks the emergency fund, hides it when one exists, and never creates a goal of 0', function () {
    $html = $this->actingAs($this->owner)->get(route('workspace.planning.catalogue', $this->ws))->getContent();
    preg_match('/data-testid="catalogue-emergency_fund"/', $html, $m);
    expect($m)->not->toBeEmpty();
    expect(LineCatalogue::item('emergency_fund')[4])->toBeFalse();

    // Ticked without an amount: not created (even when "create at 0" is chosen).
    $this->post(route('workspace.planning.catalogue.store', $this->ws), ['month' => '2026-11', 'empty_lines' => 'create', 'items' => ['emergency_fund' => ['on' => '1', 'name' => 'Fonds d’urgence']]]);
    expect(Goal::query()->count())->toBe(0);

    // With essential spending planned: target = 3 months of it.
    planLine($this->ws, Category::query()->where('system_key', 'housing')->sole(), '2026-11', '1000');
    $this->post(route('workspace.planning.catalogue.store', $this->ws), ['month' => '2026-11', 'items' => ['emergency_fund' => ['on' => '1', 'name' => 'Fonds d’urgence', 'amount' => '100']]]);
    $goal = Goal::query()->sole();
    expect((string) $goal->target_amount)->toBe('3000.00')->and($goal->type)->toBe('emergency');

    $this->get(route('workspace.planning.catalogue', $this->ws))->assertDontSee('data-testid="catalogue-emergency_fund"', false);
});

it('#2 a goal without target is never "reached" and does not show 100 %', function () {
    $math = GoalMath::summary('EUR', '0.00', '0.00', null, '2026-11');
    expect($math['reached'])->toBeFalse()->and($math['progress_pct'])->toBe('0.00')->and($math['no_target'])->toBeTrue();

    makeGoal($this->ws, 'Ancien fonds', ['target_amount' => '0.00', 'type' => 'emergency']);
    $this->actingAs($this->owner)->get(route('workspace.goals', $this->ws))->assertSee('Pas encore de montant cible')->assertDontSee('Objectif atteint');
    $this->get(route('workspace.reports', $this->ws))->assertOk()->assertDontSee('100 %');

    // An emergency fund cannot be created at 0 when nothing essential is planned.
    $this->post(route('workspace.goals.store', $this->ws), ['name' => 'Urgence', 'type' => 'emergency', 'cover_months' => 3])->assertSessionHasErrors('target_amount');
    $this->post(route('workspace.goals.store', $this->ws), ['name' => 'Vélo', 'target_amount' => '0'])->assertSessionHasErrors('target_amount');
});

it('#2 the migration gives zero-target goals a real target', function () {
    $g = makeGoal($this->ws, 'Projet', ['target_amount' => '0.00', 'monthly_amount' => '50.00']);
    (include database_path('migrations/2026_01_01_001200_round5_goal_targets.php'))->up();
    expect((string) $g->fresh()->target_amount)->toBe('600.00');
});

it('#3 a yearly catalogue line asks its due month, repeats every year on it and is provisioned', function () {
    $this->actingAs($this->owner)->get(route('workspace.planning.catalogue', $this->ws))
        ->assertSee('name="items[property_tax][due_month]"', false)
        ->assertSee('<option value="10" selected>', false);   // default: 12 months from now (Nov → Oct)

    $this->post(route('workspace.planning.catalogue.store', $this->ws), ['month' => '2026-11', 'items' => [
        'property_tax' => ['on' => '1', 'name' => 'Taxes foncières', 'amount' => '1 200', 'due_month' => '6'],
    ]])->assertSessionHasNoErrors();

    $cat = Category::query()->where('system_key', 'property_tax')->sole();
    $rule = RecurringRule::query()->where('category_id', $cat->id)->sole();
    expect($rule->frequency)->toBe('annual')->and($rule->anchor_date->format('Y-m'))->toBe('2027-06')
        ->and((string) $cat->annual_target)->toBe('1200.00')->and($cat->due_month)->toBe(6);

    // The amount is not lost: Nov → Jun = 8 months of 150, bill paid from the reserve in June.
    $r = engineFor($this->ws, '2026-11-25', '2027-07');
    expect($r->month('2026-11')->plannedProvisions)->toBe('150.00')
        ->and($r->month('2027-06')->plannedExpenses)->toBe('1200.00')
        ->and($r->month('2027-06')->provisionRelease)->toBe('1200.00');
});

it('#3 "Every year" in Recurring offers a monthly provision (on by default)', function () {
    $cat = makeCategory($this->ws, 'Assurance auto');
    $this->actingAs($this->owner)->get(route('workspace.recurring', $this->ws))->assertSee('data-testid="spread-option"', false);
    $this->post(route('workspace.recurring.store', $this->ws), [
        'kind' => 'expense', 'target' => $cat->public_id, 'amount' => '900', 'frequency' => 'annual', 'anchor_date' => '2027-03-15', 'spread' => '1',
    ])->assertSessionHasNoErrors();
    expect((string) $cat->fresh()->annual_target)->toBe('900.00')->and($cat->fresh()->due_month)->toBe(3);

    $other = makeCategory($this->ws, 'Cotisation club');
    $this->post(route('workspace.recurring.store', $this->ws), [
        'kind' => 'expense', 'target' => $other->public_id, 'amount' => '120', 'frequency' => 'annual', 'anchor_date' => '2027-05-01', 'spread' => '0',
    ]);
    expect($other->fresh()->annual_target)->toBeNull();
});

it('#3 no longer says that monthly amounts are never divided', function () {
    $this->actingAs($this->owner)->get(route('workspace.categories', $this->ws))->assertDontSee('ne sont jamais divisés')->assertSee('facture annuelle');
});

it('#5 Planning shows the annual bills with planned and actual reserve, and adds one', function () {
    $this->actingAs($this->owner)->get(route('workspace.planning', $this->ws))
        ->assertSee('Factures annuelles')->assertSee('data-testid="annual-bills-empty"', false)->assertSee('data-testid="add-annual-bill"', false);

    $this->post(route('workspace.planning.lines.store', $this->ws), [
        'type' => 'expense', 'name' => 'Assurance habitation', 'amount' => '600', 'scope' => 'recurring', 'frequency' => 'annual', 'due_month' => '4', 'month' => '2026-11',
    ])->assertSessionHasNoErrors();
    $cat = Category::query()->where('name', 'Assurance habitation')->sole();
    expect($cat->due_month)->toBe(4)->and(RecurringRule::query()->where('category_id', $cat->id)->value('frequency'))->toBe('annual');

    // Nov → Apr = 6 months: 100 a month. Left to assign counts the provision.
    $this->get(route('workspace.planning', [$this->ws, 'month' => '2026-12']))
        ->assertSee('data-testid="annual-bill"', false)->assertSee('Réserve prévue')->assertSee('Réserve réelle');
    $funds = app(PlannerInsights::class)->sinkingFunds($this->ws, CarbonImmutable::parse('2026-12-01'));
    expect($funds[0]['monthly'])->toBe('100.00')->and($funds[0]['reserve'])->toBe('200.00')->and($funds[0]['actual_reserve'])->toBeNull();   // Round 6: a future month has no actual reserve yet
    expect(app(PlannerInsights::class)->sinkingFunds($this->ws, CarbonImmutable::parse('2026-11-01'))[0]['actual_reserve'])->toBe('100.00');

    // Paid early in part: the actual reserve goes down, the planned one does not.
    spend($this->ws, $cat, '50', '2026-11-20');
    $funds = app(PlannerInsights::class)->sinkingFunds($this->ws, CarbonImmutable::parse('2026-11-01'));
    expect($funds[0]['actual_reserve'])->toBe('50.00')->and($funds[0]['reserve'])->toBe('100.00');

    // A yearly bill needs its amount.
    $this->post(route('workspace.planning.lines.store', $this->ws), ['type' => 'expense', 'name' => 'Taxe', 'scope' => 'recurring', 'frequency' => 'annual', 'month' => '2026-11'])
        ->assertSessionHasErrors('amount');
});

it('#5 left to assign subtracts the provisions', function () {
    $salary = makeIncomeSource($this->ws, 'Salaire');
    planLine($this->ws, $salary, '2026-11', '2000');
    $this->actingAs($this->owner)->post(route('workspace.planning.lines.store', $this->ws), [
        'type' => 'expense', 'name' => 'Assurance', 'amount' => '1200', 'scope' => 'recurring', 'frequency' => 'annual', 'due_month' => '10', 'month' => '2026-11',
    ]);
    // 1200 over Nov → Oct = 100 a month.
    $this->get(route('workspace.planning', [$this->ws, 'month' => '2026-11']))->assertSee('Reste à attribuer');
    $row = engineFor($this->ws, '2026-11-25', '2026-11')->month('2026-11');
    expect(PlannerInsights::leftToAssign($row->plannedIncome, $row->plannedExpenses, $row->plannedSavings, 'EUR', $row->plannedProvisions, $row->provisionRelease))->toBe('1900.00');
});

it('#8 shows recurring items as cards with next date, and ended ones in their own tab', function () {
    $cat = makeCategory($this->ws, 'Abonnement de streaming familial avec option sport et cinéma');
    $live = makeFor($this->ws, RecurringRule::class, ['kind' => 'expense', 'category_id' => $cat->id, 'amount' => '25', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2026-11-05', 'auto_pay' => true]);
    $old = makeCategory($this->ws, 'Ancien loyer');
    makeFor($this->ws, RecurringRule::class, ['kind' => 'expense', 'category_id' => $old->id, 'amount' => '900', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2026-01-01', 'end_date' => '2026-10-31']);

    $html = $this->actingAs($this->owner)->get(route('workspace.recurring', $this->ws))->assertOk()
        ->assertSee('data-testid="tab-active"', false)->assertSee('Terminés (1)')
        ->assertSee('Prochaine date : 5 déc. 2026')->assertSee('paiement automatique')
        ->assertSee('Abonnement de streaming familial avec option sport et cinéma')->getContent();
    // Full name wraps instead of being cut.
    expect($html)->toContain('break-words font-medium');
    $ended = substr($html, strpos($html, 'data-testid="ended-panel"'));
    expect($ended)->toContain('Ancien loyer');
});

it('#5 a bill added today in an older space is not provisioned retroactively', function () {
    $ws = workspaceFor($this->owner, ['type' => 'personal', 'start_month' => '2026-01-01']);
    $this->actingAs($this->owner)->post(route('workspace.planning.lines.store', $ws), [
        'type' => 'expense', 'name' => 'Assurance auto', 'amount' => '1200', 'scope' => 'recurring', 'frequency' => 'annual', 'due_month' => '10', 'month' => '2026-11',
    ])->assertSessionHasNoErrors();
    $funds = app(PlannerInsights::class)->sinkingFunds($ws->fresh(), CarbonImmutable::parse('2026-11-01'));
    // Nov 2026 → Oct 2027: 12 shares of 100; nothing "already set aside" from January.
    expect($funds[0]['monthly'])->toBe('100.00')->and($funds[0]['reserve'])->toBe('100.00')->and($funds[0]['due'])->toBe('2027-10');
});
