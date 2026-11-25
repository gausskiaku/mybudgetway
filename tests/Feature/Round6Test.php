<?php

use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\PlannerInsights;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\DefaultCategories;
use App\Modules\Planning\Services\LineCatalogue;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;

/*
| Round 6 (user test round 4, 18/20). Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Sofia', 'locale' => 'fr']);
    $this->ws = workspaceFor($this->owner, ['type' => 'personal', 'start_month' => '2026-11-01', 'currency' => 'EUR']);
    $this->actingAs($this->owner);
});

it('#1 the actual reserve of a 1 200 bill is never 2 400, and a future month has none', function () {
    $this->post(route('workspace.planning.lines.store', $this->ws), [
        'type' => 'expense', 'name' => 'Taxes foncières', 'amount' => '1200', 'scope' => 'recurring', 'frequency' => 'annual', 'due_month' => '10', 'month' => '2026-11',
    ])->assertSessionHasNoErrors();
    $insights = app(PlannerInsights::class);

    // October 2027, seen today (November 2026): planned reserve 1 200, no actual reserve yet.
    $oct = $insights->sinkingFunds($this->ws->fresh(), CarbonImmutable::parse('2027-10-01'))[0];
    expect($oct['reserve'])->toBe('1200.00')->and($oct['actual_reserve'])->toBeNull();
    $this->get(route('workspace.planning', [$this->ws, 'month' => '2027-10']))->assertSee('Réserve réelle à ce jour')
        ->assertDontSee('2 400,00', false);

    // Current month: what was set aside so far.
    expect($insights->sinkingFunds($this->ws->fresh(), CarbonImmutable::parse('2026-11-01'))[0]['actual_reserve'])->toBe('100.00');

    // In October 2027 itself, bill paid: the reserve is used (0), not 2 400.
    $this->travelTo(CarbonImmutable::parse('2027-10-20 10:00:00'));
    $cat = Category::query()->where('name', 'Taxes foncières')->sole();
    $f = $insights->sinkingFunds($this->ws->fresh(), CarbonImmutable::parse('2027-10-01'))[0];
    expect($f['actual_reserve'])->toBe('1200.00');                 // set aside, not paid yet
    spend($this->ws, $cat, '1200', '2027-10-15');
    $f = $insights->sinkingFunds($this->ws->fresh(), CarbonImmutable::parse('2027-10-01'))[0];
    expect($f['actual_reserve'])->toBe('0.00')->and($f['reserve'])->toBe('1200.00');
});

it('#2 a personal amount repeats every month by default, and an old year-only one can be extended', function () {
    $noah = User::factory()->create(['name' => 'Noah']);
    $household = workspaceFor($this->owner, ['name' => 'Foyer', 'start_month' => '2026-11-01', 'currency' => 'EUR']);
    addMember($household, 'member', $noah);
    $noahPersonal = workspaceFor($noah, ['type' => 'personal', 'start_month' => '2026-11-01', 'currency' => 'EUR']);
    $cat = makeCategory($household, 'Montant personnel', ['icon' => 'wallet']);
    $this->post(route('workspace.allowances.store', $household), ['member' => $noah->public_id, 'category' => $cat->public_id]);
    $link = AllowanceLink::query()->sole();
    $this->actingAs($noah)->post(route('allowance-requests.accept', $link->public_id), ['personal' => $noahPersonal->public_id])->assertSessionHasNoErrors();

    $html = $this->actingAs($this->owner)->get(route('workspace.allowances', $household))->getContent();
    expect($html)->toContain('<option value="recurring" selected');

    $this->put(route('workspace.allowances.plan', [$household, $link->public_id]), ['month' => '2026-11', 'amount' => '200', 'scope' => 'recurring'])->assertSessionHasNoErrors();
    $p = engineFor($noahPersonal, '2026-11-25', '2027-06');
    expect($p->month('2027-01')->plannedIncome)->toBe('200.00')->and($p->month('2027-06')->plannedIncome)->toBe('200.00');
    expect(RecurringRule::query()->withoutGlobalScopes()->where('member_id', $noah->id)->count())->toBe(1);

    // A raise from March: earlier months keep 200.
    $this->put(route('workspace.allowances.plan', [$household, $link->public_id]), ['month' => '2027-03', 'amount' => '250', 'scope' => 'recurring']);
    $p = engineFor($noahPersonal, '2026-11-25', '2027-06');
    expect($p->month('2027-02')->plannedIncome)->toBe('200.00')->and($p->month('2027-04')->plannedIncome)->toBe('250.00');
});

it('#2 "Extend every month" continues an allowance planned only until December', function () {
    $noah = User::factory()->create(['name' => 'Noah']);
    $household = workspaceFor($this->owner, ['name' => 'Foyer', 'start_month' => '2026-11-01', 'currency' => 'EUR']);
    addMember($household, 'member', $noah);
    $noahPersonal = workspaceFor($noah, ['type' => 'personal', 'start_month' => '2026-11-01', 'currency' => 'EUR']);
    $cat = makeCategory($household, 'Montant personnel', ['icon' => 'wallet']);
    $this->post(route('workspace.allowances.store', $household), ['member' => $noah->public_id, 'category' => $cat->public_id]);
    $link = AllowanceLink::query()->sole();
    $this->actingAs($noah)->post(route('allowance-requests.accept', $link->public_id), ['personal' => $noahPersonal->public_id]);
    $this->actingAs($this->owner)->put(route('workspace.allowances.plan', [$household, $link->public_id]), ['month' => '2026-11', 'amount' => '200', 'scope' => 'forward']);
    expect(engineFor($noahPersonal, '2026-11-25', '2027-03')->month('2027-01')->plannedIncome)->toBe('0.00');

    $this->get(route('workspace.allowances', $household))->assertSee('data-testid="allowance-extend"', false);
    $this->post(route('workspace.allowances.extend', [$household, $link->public_id]))->assertSessionHas('toast');
    $p = engineFor($noahPersonal, '2026-11-25', '2027-06');
    expect($p->month('2026-12')->plannedIncome)->toBe('200.00')->and($p->month('2027-01')->plannedIncome)->toBe('200.00')
        ->and($p->month('2027-06')->plannedIncome)->toBe('200.00');
    $this->get(route('workspace.allowances', $household))->assertDontSee('data-testid="allowance-extend"', false);
});

it('#3 "Taxes foncières" is not a duplicate of "Logement", while "Loyer" still is', function () {
    $logement = [(object) ['system_key' => 'housing', 'name' => 'Logement']];
    expect(LineCatalogue::probableMatch('property_tax', $logement))->toBeNull()
        ->and(LineCatalogue::probableMatch('home_insurance', $logement))->toBeNull()
        ->and(LineCatalogue::probableMatch('rent', $logement))->toBe('Logement')
        ->and(LineCatalogue::probableMatch('property_tax', [(object) ['system_key' => null, 'name' => 'Ma taxe foncière']]))->toBe('Ma taxe foncière');

    app(DefaultCategories::class)->createFor($this->ws->id, 'fr');
    $this->get(route('workspace.planning.catalogue', $this->ws))
        ->assertSee('data-testid="probable-rent"', false)->assertDontSee('data-testid="probable-property_tax"', false);
});

it('#4 onboarding shows the chosen currency next to every amount', function () {
    $html = $this->get(route('workspace.onboarding', $this->ws))->assertOk()->getContent();
    expect($html)->toContain('x-model="currency"')
        ->toContain('data-testid="ob-currency-savings_amount">EUR</span>')
        ->toContain('data-testid="ob-currency-income_amount">EUR</span>')
        ->not->toContain('(CAD)');
});

it('#5 a self-proposal says "you proposed", an income not started yet is hidden, tab bars hide their scrollbar', function () {
    $noah = User::factory()->create(['name' => 'Noah Diallo', 'locale' => 'fr']);
    $household = workspaceFor($this->owner, ['name' => 'Foyer Okafor', 'start_month' => '2026-11-01']);
    addMember($household, 'member', $noah);
    workspaceFor($noah, ['type' => 'personal', 'start_month' => '2026-11-01']);
    $cat = makeCategory($household, 'Montant personnel', ['icon' => 'wallet']);
    $this->actingAs($noah)->post(route('workspace.allowances.store', $household), ['member' => $noah->public_id, 'category' => $cat->public_id])->assertSessionHasNoErrors();
    $this->get(route('allowance-requests'))->assertSee('Vous avez proposé')->assertDontSee('Noah Diallo propose');

    // "Prime" starts in December: not shown in November with 0,00.
    $this->actingAs($this->owner);
    app(CurrentWorkspace::class)->set(null);
    $prime = makeIncomeSource($this->ws, 'Prime');
    $rule = makeFor($this->ws, RecurringRule::class, ['kind' => 'income', 'income_source_id' => $prime->id, 'amount' => '350', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2026-12-15']);
    app(RecurringGenerator::class)->generate($rule);
    $nov = $this->get(route('workspace.planning', [$this->ws, 'month' => '2026-11']))->getContent();
    $income = substr($nov, strpos($nov, __('planning.income')));
    expect($income)->not->toContain('Prime');
    $this->get(route('workspace.planning', [$this->ws, 'month' => '2026-12']))->assertSee('Prime');

    $goal = makeGoal($this->ws, 'Vélo');
    // Round 7: the goal tabs no longer scroll at all (one row of equal columns); other tab bars hide their scrollbar.
    $this->get(route('workspace.goals.show', [$this->ws, $goal]))->assertSee('data-testid="goal-tabs"', false)->assertDontSee('overflow-x-auto px-4 pb-1', false);
    expect(file_get_contents(resource_path('css/app.css')))->toContain('.no-scrollbar::-webkit-scrollbar { display: none; }');
});

it('#7 the README says local automatic payments and rates need schedule:work', function () {
    expect(file_get_contents(base_path('README.md')))->toContain('only happen while `php artisan schedule:work` runs');
});
