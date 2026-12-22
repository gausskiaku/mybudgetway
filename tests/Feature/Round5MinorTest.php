<?php

use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Scenarios\Models\Scenario;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/*
| Round 5 #9 (goal page in sections, formats), #10 (minor items) and #11
| (applier name, ECB text per source, calmer Planning, projected vs planned).
| Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Sofia', 'locale' => 'fr']);
    $this->ws = workspaceFor($this->owner, ['type' => 'personal', 'start_month' => '2026-11-01', 'currency' => 'EUR']);
    $this->actingAs($this->owner);
});

it('#9 the goal page shows one section at a time, "Statut" capitalised, French amounts in inputs', function () {
    $goal = makeGoal($this->ws, 'Vélo', ['target_amount' => '1200.00', 'monthly_amount' => '100.00']);
    $html = $this->get(route('workspace.goals.show', [$this->ws, $goal]))->assertOk()->getContent();
    foreach (['overview', 'items', 'funding', 'movements', 'settings'] as $tab) {
        expect($html)->toContain('data-testid="goal-tab-'.$tab.'"')->toContain('id="goal-panel-'.$tab.'"');
    }
    expect($html)->toContain('>Statut<')->not->toContain('>statut<')
        ->toContain('value="100,00"')->toContain('value="1200,00"')->not->toContain('value="100.00"');
});

it('#9 "+ Ajouter un poste" asks name, type, amount and repeat first; icon and colour are collapsed', function () {
    $html = $this->get(route('workspace.planning', $this->ws))->getContent();
    $form = substr($html, strpos($html, 'data-testid="add-line-form"'));
    $amount = strpos($form, 'id="al_amount"');
    $scope = strpos($form, 'name="scope"');
    $custom = strpos($form, 'data-testid="add-line-customize"');
    $picker = strpos($form, 'data-testid="icon-picker"');
    expect($amount)->toBeLessThan($custom)->and($scope)->toBeLessThan($custom)->and($custom)->toBeLessThan($picker)
        ->and(substr($form, $custom - 200, 200))->toContain('<details');
});

it('#10 income form errors show once, next to the form that failed', function () {
    makeIncomeSource($this->ws, 'Salaire');
    makeIncomeSource($this->ws, 'Prime');
    $this->from(route('workspace.income', $this->ws))->post(route('workspace.income.store', $this->ws), ['name' => 'Pige', 'frequency' => 'monthly']);
    $html = $this->get(route('workspace.income', $this->ws))->getContent();
    expect(substr_count($html, 'Le champ montant est obligatoire'))->toBe(1);
});

it('#10 money put aside shows in Transactions with a "Savings" badge and its own filter, never as spending', function () {
    $goal = makeGoal($this->ws, 'Vacances');
    makeFor($this->ws, GoalMovement::class, ['goal_id' => $goal->id, 'type' => 'contribution', 'amount' => '80', 'occurred_on' => '2026-11-20']);
    $cat = makeCategory($this->ws, 'Loisirs');
    spend($this->ws, $cat, '30', '2026-11-21');

    $this->get(route('workspace.transactions', $this->ws))->assertOk()
        ->assertSee('data-testid="savings-row"', false)->assertSee('Épargne')->assertSee('Vacances')
        ->assertSee('data-testid="transaction-row"', false);
    $this->get(route('workspace.transactions', [$this->ws, 'type' => 'savings']))
        ->assertSee('data-testid="savings-row"', false)->assertDontSee('data-testid="transaction-row"', false);
    $this->get(route('workspace.transactions', [$this->ws, 'type' => 'expense']))
        ->assertDontSee('data-testid="savings-row"', false);
    // Not spending: expenses of the month stay 30.
    expect(engineFor($this->ws, '2026-11-25', '2026-11')->month('2026-11')->actualExpenses)->toBe('30.00');
});

it('#10 no "Loisirs / Loisirs", a short search placeholder, and the currency named', function () {
    $cat = makeCategory($this->ws, 'Loisirs');
    spend($this->ws, $cat, '30', '2026-11-21');
    $html = $this->get(route('workspace.transactions', $this->ws))->getContent();
    $row = substr($html, strpos($html, 'data-testid="transaction-row"'), 2500);
    expect(substr_count(strip_tags($row), 'Loisirs'))->toBe(1)
        ->and($html)->toContain('placeholder="Rechercher…"');

    $salary = makeIncomeSource($this->ws, 'Salaire');
    planLine($this->ws, $salary, '2026-11', '2000');
    $this->get(route('workspace.planning', $this->ws))->assertSee('chaque euro reçoit un rôle')->assertDontSee('euro ou dollar');
});

it('#10 sheets prefill amounts in French and chart axes follow the page language', function () {
    $cat = makeCategory($this->ws, 'Courses');
    planLine($this->ws, $cat, '2026-11', '820');
    $tx = spend($this->ws, $cat, '45.5', '2026-11-21');
    expect($this->get(route('workspace.planning', $this->ws))->getContent())->toContain("amount: '820,00'");
    expect($this->get(route('workspace.transactions.edit', [$this->ws, $tx]))->getContent())->toContain('value="45,50"');
    expect(file_get_contents(resource_path('js/charts.js')))->toContain('callback: (v) => axisFmt.format(v)');
});

it('#11 the applied badge names who applied it ("you" for oneself)', function () {
    $other = addMember($this->ws, 'editor');
    $s = makeFor($this->ws, Scenario::class, ['name' => 'Déménagement', 'start_month' => '2026-12-01', 'horizon_months' => 12, 'status' => 'applied', 'applied_at' => now(), 'applied_by' => $this->owner->id, 'created_by' => $this->owner->id]);
    $this->get(route('workspace.whatif.show', [$this->ws, $s]))->assertSee('par vous')->assertDontSee('par —');
    $html = $this->actingAs($other)->get(route('workspace.whatif.show', [$this->ws, $s]))->assertOk()->getContent();
    $badge = strip_tags(substr($html, strpos($html, 'data-testid="applied-badge"'), 600));
    expect($badge)->toContain('Sofia')->not->toContain('—');
});

it('#11 the exchange-rate text depends on where the rate comes from', function () {
    $html = file_get_contents(resource_path('views/planning/allowance-requests.blade.php'));
    expect($html)->toContain('data-testid="rate-warning-manual"')->toContain('x-show="! suggestion"')
        ->toContain('data-testid="rate-warning-ecb"');
    expect(__('allowance.rate_warning_ecb', ['from' => 'EUR'], 'fr'))->not->toContain('1,000000');
});

it('#11 Planning hides lines with no budget and no spending behind "Show all"', function () {
    $food = makeCategory($this->ws, 'Courses');
    makeCategory($this->ws, 'Cadeaux');
    makeCategory($this->ws, 'Jardin');
    planLine($this->ws, $food, '2026-11', '300');
    $html = $this->get(route('workspace.planning', $this->ws))->getContent();
    expect($html)->toContain('Afficher tout (2 sans budget)')->toContain('data-testid="show-all-categories"')
        ->and(substr_count($html, 'data-quiet'))->toBe(2);
});

it('#11 one month-end headline, the planned one secondary with an explanation', function () {
    $html = $this->get(route('workspace.planning', $this->ws))->getContent();
    $headline = strpos($html, 'data-testid="month-end"');
    $planned = strpos($html, 'data-testid="planned-closing"');
    expect($headline)->toBeLessThan($planned)->and($html)->toContain('role="tooltip"')->toContain('Qu’est-ce que la fin de mois prévue ?');
    $this->get(route('workspace.dashboard', $this->ws))->assertSee('data-testid="planned-closing"', false);
});

it('#12 Admin > System warns when the scheduler is stale, and the docs say automatic payments need it', function () {
    $admin = User::factory()->platformAdmin()->create(['locale' => 'fr']);
    Cache::forget('scheduler.last_run');
    $this->actingAs($admin)->get(route('admin.system'))->assertOk()
        ->assertSee('data-testid="scheduler-warning"', false)->assertSee('les paiements automatiques ne sont pas enregistrés')
        ->assertSee('cd '.base_path().' && ')->assertSee('artisan schedule:run');

    Cache::forever('scheduler.last_run', now()->toIso8601String());
    $this->get(route('admin.system'))->assertDontSee('data-testid="scheduler-warning"', false);
    // Clearing the caches does not make a working cron look stopped.
    $this->post(route('admin.system.caches'));
    expect(Cache::get('scheduler.last_run'))->not->toBeNull();

    expect(file_get_contents(base_path('README.md')))->toContain('**Automatic payments**')
        ->and(file_get_contents(base_path('docs/deploiement-hostpapa.md')))->toContain('sans cette ligne, les paiements automatiques ne sont jamais enregistrés');
});
