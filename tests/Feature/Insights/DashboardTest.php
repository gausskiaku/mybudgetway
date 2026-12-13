<?php

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\PlanEntry;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-04-15 09:00:00'));
    $this->owner = User::factory()->create();
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01', 'opening_balance' => '0']);
});

it('scenario E on the dashboard: shows the carried deficit and explains each month', function () {
    $general = makeCategory($this->ws, 'General');
    $salary = makeIncomeSource($this->ws);
    foreach ([['2027-01', '8000', '9000'], ['2027-02', '8000', '8500'], ['2027-03', '8000', '7000']] as [$m, $in, $out]) {
        $entry = planLine($this->ws, $salary, $m, $in);
        planLine($this->ws, $general, $m, $out);
        earn($this->ws, $in, $m.'-05', $entry);
        spend($this->ws, $general, $out, $m.'-10');
    }

    $html = $this->actingAs($this->owner)->get(route('workspace.dashboard', [$this->ws, 'month' => '2027-03']))
        ->assertOk()->getContent();

    expect($html)->toContain('500.00')                        // March closing −500
        ->toContain(__('finance.actual_negative'))
        ->toContain('January 2027 created a deficit of CA$1,000.00, carried into February 2027.')
        ->toContain('February 2027 increased the accumulated deficit to CA$1,500.00.')
        ->toContain('March 2027 reduced the accumulated deficit to CA$500.00.')
        ->toContain('data-chart=');
});

it('shows budget status counts and the 80 % warning (scenario G)', function () {
    $groceries = makeCategory($this->ws, 'Groceries');
    planLine($this->ws, $groceries, '2027-04', '1000');
    spend($this->ws, $groceries, '800', '2027-04-10');

    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))
        ->assertOk()
        ->assertSee(__('finance.status.warning'))
        ->assertSee('Groceries')
        ->assertSee('80 %');

    spend($this->ws, $groceries, '200.01', '2027-04-11');
    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertSee(__('finance.status.exceeded'));
});

it('lists expected income with a received button', function () {
    $salary = makeIncomeSource($this->ws, 'Main salary');
    planLine($this->ws, $salary, '2027-04', '3000');

    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))
        ->assertSee('Main salary')->assertSee(__('ledger.mark_received'));
});

it('raises the overall warnings once', function () {
    $rent = makeCategory($this->ws, 'Rent');
    planLine($this->ws, $rent, '2027-04', '2500');

    $html = $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->getContent();
    expect(substr_count($html, 'Planned spending and savings exceed planned income'))->toBe(1);
});

it('offers the annual and custom periods', function () {
    $this->actingAs($this->owner)->get(route('workspace.dashboard', [$this->ws, 'period' => 'year', 'year' => 2027]))->assertOk()->assertSee('2027');
    $this->actingAs($this->owner)->get(route('workspace.dashboard', [$this->ws, 'period' => 'custom', 'from' => '2027-02', 'to' => '2027-05']))->assertOk();
    $this->actingAs($this->owner)->get(route('workspace.dashboard', [$this->ws, 'month' => '2027-05']))->assertOk()->assertSee(__('dashboard.projection'));
    $this->actingAs($this->owner)->get(route('workspace.dashboard', [$this->ws, 'month' => 'garbage']))->assertOk();
});

it('shows the onboarding card for an empty space and builds a first plan', function () {
    $groceries = makeCategory($this->ws, 'Groceries');

    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertSee(__('dashboard.onboarding.card_title'));
    $this->actingAs($this->owner)->get(route('workspace.onboarding', $this->ws))->assertOk()->assertSee('Groceries');

    $this->actingAs($this->owner)->post(route('workspace.onboarding.store', $this->ws), [
        'income_name' => 'Salary', 'income_amount' => '2000', 'income_frequency' => 'biweekly', 'income_date' => '2027-04-02',
        'spend' => [$groceries->public_id => '600'],
        'opening_balance' => '-300',
    ])->assertRedirect(route('workspace.dashboard', $this->ws));

    $r = engineFor($this->ws, '2027-04-15', '2027-12');
    // Biweekly from April 2: Apr 2, 16, 30 → 3 paychecks in April.
    expect($r->month('2027-04')->plannedIncome)->toBe('6000.00')
        ->and($r->month('2027-05')->plannedIncome)->toBe('4000.00')
        ->and($r->month('2027-04')->plannedExpenses)->toBe('600.00')
        ->and($r->month('2027-12')->plannedExpenses)->toBe('600.00')
        ->and($this->ws->fresh()->opening_balance)->toBe('-300.00')
        ->and(PlanEntry::query()->withoutGlobalScopes()->where('kind', 'income')->count())->toBeGreaterThan(20);

    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertDontSee(__('dashboard.onboarding.card_title'));
});

it('lets a member without plan rights see the dashboard but not the onboarding', function () {
    $this->ws->update(['members_can_edit_plan' => false]);
    $member = addMember($this->ws, 'member');

    $this->actingAs($member)->get(route('workspace.dashboard', $this->ws))->assertOk();
    $this->actingAs($member)->get(route('workspace.onboarding', $this->ws))->assertForbidden();
});

it('renders in French', function () {
    $this->owner->update(['locale' => 'fr']);
    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertOk()->assertSee('Aperçu')->assertSee('Votre solde, mois après mois');
});
