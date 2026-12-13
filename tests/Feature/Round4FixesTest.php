<?php

use App\Modules\Engine\Warnings;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\PlanStatus;
use App\Modules\Ledger\Livewire\QuickAdd;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Scenarios\Models\ScenarioChange;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Services\WorkspaceService;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
| Round 4, findings A–H of the second user test. Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Ines', 'locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['start_month' => '2026-11-01']);
});

it('A: an applied scenario is marked, shows what changed, and can never be applied twice', function () {
    $salary = makeIncomeSource($this->ws, 'Salary');
    $rule = makeFor($this->ws, RecurringRule::class, ['kind' => 'income', 'income_source_id' => $salary->id, 'amount' => '2400', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2026-11-25']);
    app(RecurringGenerator::class)->generate($rule);
    $scenario = makeFor($this->ws, Scenario::class, ['name' => 'Raise', 'start_month' => '2027-01-01', 'horizon_months' => 12, 'status' => 'draft']);
    makeFor($this->ws, ScenarioChange::class, ['scenario_id' => $scenario->id, 'target_type' => 'income_source', 'target_id' => $salary->id, 'mode' => 'percent', 'amount' => '5', 'start_month' => '2027-01-01', 'one_time' => false]);

    $this->actingAs($this->owner)->post(route('workspace.whatif.apply', [$this->ws, $scenario]), ['confirm' => '1'])->assertRedirect();
    $scenario->refresh();
    expect($scenario->isApplied())->toBeTrue()->and($scenario->applied_by)->toBe($this->owner->id)
        ->and($scenario->applied_summary['rules'])->toHaveCount(1);
    expect(engineFor($this->ws, '2026-11-25', '2027-12')->month('2027-03')->plannedIncome)->toBe('2520.00');

    // The page shows the badge and the changes, no "Apply" button, but "Duplicate as a new scenario".
    $this->get(route('workspace.whatif.show', [$this->ws, $scenario]))
        ->assertSee('data-testid="applied-badge"', false)->assertSee('data-testid="applied-summary"', false)
        ->assertDontSee('data-testid="apply-button"', false)->assertSee(__('scenarios.duplicate_as_new'));
    $this->get(route('workspace.whatif.preview', [$this->ws, $scenario]))->assertRedirect(route('workspace.whatif.show', [$this->ws, $scenario]));

    // A second apply changes nothing (2,520 stays 2,520, not 2,646).
    $this->post(route('workspace.whatif.apply', [$this->ws, $scenario]), ['confirm' => '1'])
        ->assertRedirect(route('workspace.whatif.show', [$this->ws, $scenario]))->assertSessionHasErrors('scenario');
    expect(engineFor($this->ws, '2026-11-25', '2027-12')->month('2027-03')->plannedIncome)->toBe('2520.00');

    // Duplicating gives a fresh draft.
    $this->post(route('workspace.whatif.duplicate', [$this->ws, $scenario]))->assertRedirect();
    expect(Scenario::query()->where('status', 'draft')->count())->toBe(1);
});

it('B: the top banner and the card use the same figure, and only one banner is shown', function () {
    $salary = makeIncomeSource($this->ws);
    $food = makeCategory($this->ws, 'Food');
    planLine($this->ws, $salary, '2026-11', '1000');
    planLine($this->ws, $food, '2026-11', '3000');            // plan over income
    planLine($this->ws, $food, '2027-01', '3000');            // later deficit
    spend($this->ws, $food, '3600', '2026-11-05');            // big gap, negative month end

    $html = $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->getContent();
    expect(substr_count($html, 'data-warning='))->toBeGreaterThan(1)
        ->and(preg_match_all('/<p class="flex items-start gap-2 rounded-\[12px\] border border-warning/', $html))->toBe(1)
        ->and($html)->toContain(__('dashboard.more_alerts', ['count' => 1]) === 'dashboard.more_alerts' ? 'more alert' : 'more alert');

    // The gap warning, when shown, uses the projected month end vs plan (same as the card).
    $w = Warnings::for(engineFor($this->ws, '2026-11-25', '2027-06'), '2026-11', '1', 0);
    $gap = collect($w)->firstWhere('code', 'gap');
    $status = PlanStatus::headline(engineFor($this->ws, '2026-11-25', '2027-06')->month('2026-11'));
    expect($gap['params']['amount'])->toBe($status['diff'])->and($gap['params']['basis'])->toBe('projected');
});

it('C: no "Shared" choice anywhere in a personal space, and the quick-add save button has a name', function () {
    $personal = workspaceFor($this->owner, ['type' => 'personal', 'start_month' => '2026-11-01']);
    $food = makeCategory($personal, 'Food');
    $this->actingAs($this->owner);
    app(CurrentWorkspace::class)->set($personal);

    Livewire::test(QuickAdd::class, ['workspace' => $personal])
        ->assertDontSeeHtml('id="qa_member"')->assertSeeHtml('aria-label="'.__('ledger.save').'"')
        ->set('amount', '12')->set('category', $food->public_id)->call('save')->assertHasNoErrors();
    expect(Transaction::query()->sole()->member_id)->toBe($this->owner->id);

    foreach (['workspace.transactions', 'workspace.income', 'workspace.recurring'] as $route) {
        $this->get(route($route, $personal))->assertOk()->assertDontSee('value="shared"', false);
    }
});

it('D: the annual grid shows amounts in the user\'s number format', function () {
    $food = makeCategory($this->ws, 'Food');
    planLine($this->ws, $food, '2026-11', '2400');
    $this->owner->update(['locale' => 'fr']);
    $html = $this->actingAs($this->owner)->get(route('workspace.planning', [$this->ws, 'view' => 'annual', 'year' => 2026]))->getContent();
    expect(str_replace(["\u{202F}", "\u{00A0}"], ' ', $html))->toContain('2 400,00')->not->toContain('2400.00');

    // Saving a French-formatted cell works.
    $this->put(route('workspace.planning.annual', $this->ws), ['cells' => [['type' => 'category', 'target' => $food->public_id, 'month' => '2026-12', 'amount' => "2\u{202F}500,50"]]])->assertSessionHasNoErrors();
    expect(engineFor($this->ws, '2026-11-25', '2027-01')->month('2026-12')->plannedExpenses)->toBe('2500.50');
});

it('E: each action has its own counter, and a too-many page is translated with minutes', function () {
    [$invitation, $token] = app(WorkspaceService::class)->invite($this->ws, $this->owner, 'x@example.test', 'member');
    $this->actingAs($this->owner);
    for ($i = 0; $i < 8; $i++) {
        $this->get(route('invitations.show', ['token' => $token]))->assertOk();
    }
    for ($i = 0; $i < 5; $i++) {
        $this->get(route('account.export'));
    }
    // Other actions did not use up the account deletion counter.
    $this->delete(route('account.destroy'), ['password' => 'wrong', 'confirm' => '1'])->assertStatus(302);

    for ($i = 0; $i < 4; $i++) {
        $this->delete(route('account.destroy'), ['password' => 'wrong', 'confirm' => '1']);
    }
    $this->delete(route('account.destroy'), ['password' => 'wrong', 'confirm' => '1'])
        ->assertStatus(429)->assertSee('data-testid="error-429"', false)->assertSee('minute');
});

it('F: a pending allowance proposal is flagged in every space', function () {
    $household = workspaceFor(User::factory()->create(), ['type' => 'household', 'start_month' => '2026-11-01']);
    addMember($household, 'member', $this->owner);
    $cat = makeCategory($household, 'Allowance');
    AllowanceLink::create(['workspace_id' => $household->id, 'category_id' => $cat->id, 'member_id' => $this->owner->id, 'status' => 'pending', 'exchange_rate' => '1']);

    $this->actingAs($this->owner)->get(route('workspace.dashboard', $household))
        ->assertSee('data-testid="allowance-badge"', false)->assertSee('data-testid="allowance-request-card"', false)
        ->assertSee(route('allowance-requests'), false);
    $this->get(route('workspace.transactions', $this->ws))->assertSee('data-testid="allowance-badge"', false);
});

it('G: wording — 24-month horizon, French elision, no title case', function () {
    $this->actingAs($this->owner)->get(route('workspace.recurring', $this->ws))->assertSee('next 24 months');

    app()->setLocale('fr');
    expect(__('activity.planentry.changed', ['name' => 'Léa', 'month' => 'octobre 2026', 'line' => 'Épicerie']))->toBe('Léa a modifié le plan d’octobre 2026 pour Épicerie')
        ->and(__('activity.planentry.changed', ['name' => 'Léa', 'month' => 'avril 2027', 'line' => 'Loyer']))->toContain('plan d’avril 2027')
        ->and(__('activity.planentry.changed', ['name' => 'Léa', 'month' => 'août 2027', 'line' => 'Loyer']))->toContain('plan d’août 2027')
        ->and(__('activity.planentry.changed', ['name' => 'Léa', 'month' => 'novembre 2026', 'line' => 'Loyer']))->toContain('plan de novembre 2026')
        ->and(__('scenarios.from_month', ['month' => 'janvier 2027']))->toBe('à partir de janvier 2027');

    // No CSS title-casing of French sentences.
    expect(file_get_contents(resource_path('views/scenarios/apply.blade.php')))->not->toContain('<span class="capitalize">{{ __(\'scenarios.from_month\'');
});

it('H: emails never appear in invitation URLs', function () {
    [$invitation, $token] = app(WorkspaceService::class)->invite($this->ws, $this->owner, 'guest@example.test', 'member');
    auth()->logout();

    $html = $this->get(route('invitations.show', ['token' => $token]))->getContent();
    expect($html)->not->toContain('email=')->not->toContain(urlencode('guest@example.test'));
    $this->get(route('register'))->assertSee('value="guest@example.test"', false);
    $this->get(route('login'))->assertSee('value="guest@example.test"', false);
});
