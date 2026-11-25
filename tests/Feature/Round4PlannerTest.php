<?php

use App\Modules\Goals\Models\Goal;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\PlannerInsights;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Scenarios\Models\ScenarioChange;
use Carbon\CarbonImmutable;

/*
| Round 4, financial-planner recommendations (savings rate, left to assign,
| emergency fund, needs / wants / savings, sinking funds, goals behind,
| risk what-ifs). Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    $this->owner = User::factory()->create(['locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['start_month' => '2026-11-01']);
    $this->salary = makeIncomeSource($this->ws, 'Salary');
    $this->rent = makeCategory($this->ws, 'Rent', ['is_essential' => true]);
    $this->fun = makeCategory($this->ws, 'Fun');
    $this->goal = makeGoal($this->ws, 'Trip');
    planLine($this->ws, $this->salary, '2026-11', '4000');
    planLine($this->ws, $this->rent, '2026-11', '1500');
    planLine($this->ws, $this->fun, '2026-11', '500');
    planLine($this->ws, $this->goal, '2026-11', '400');
});

it('computes the savings rate exactly and shows it on the dashboard and in reports', function () {
    expect(PlannerInsights::savingsRate('400.00', '4000.00', '0.00', '0.00', 'CAD'))->toBe(['planned' => '10.00', 'actual' => null]);

    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertSee('data-testid="savings-rate"', false)->assertSee('10 %');
    $this->get(route('workspace.reports', [$this->ws, 'from' => '2026-11', 'to' => '2026-11']))->assertSee('data-testid="nws-card"', false);
});

it('shows what is left to assign and sends it to a goal', function () {
    expect(PlannerInsights::leftToAssign('4000.00', '2000.00', '400.00', 'CAD'))->toBe('1600.00');

    $this->actingAs($this->owner)->get(route('workspace.planning', [$this->ws, 'month' => '2026-11']))
        ->assertSee('data-testid="left-to-assign"', false)->assertSee('Left to assign: CA$1,600.00');
    $this->post(route('workspace.planning.assign', $this->ws), ['month' => '2026-11', 'goal' => $this->goal->public_id])->assertSessionHasNoErrors();

    $row = engineFor($this->ws, '2026-11-25', '2026-12')->month('2026-11');
    expect($row->plannedSavings)->toBe('2000.00')
        ->and(PlannerInsights::leftToAssign($row->plannedIncome, $row->plannedExpenses, $row->plannedSavings, 'CAD'))->toBe('0.00');
});

it('suggests an emergency fund target from essential spending and shows the months covered', function () {
    $this->actingAs($this->owner)->get(route('workspace.goals', $this->ws))->assertSee('data-testid="emergency-suggestion"', false)->assertSee('CA$4,500.00');

    $this->post(route('workspace.goals.store', $this->ws), ['name' => 'Emergency', 'type' => 'emergency', 'cover_months' => 6, 'initial_amount' => '3000'])->assertSessionHasNoErrors();
    $goal = Goal::query()->where('type', 'emergency')->sole();
    expect((string) $goal->target_amount)->toBe('9000.00')->and($goal->cover_months)->toBe(6);

    $this->get(route('workspace.dashboard', $this->ws))->assertSee('data-testid="emergency-coverage"', false)->assertSee('covers 2 months of essential spending (target 6)');
});

it('splits spending into needs, wants and savings against the 50/30/20 guide', function () {
    spend($this->ws, $this->rent, '1500', '2026-11-01');
    spend($this->ws, $this->fun, '600', '2026-11-10');
    earn($this->ws, '4000', '2026-11-05');

    $nws = app(PlannerInsights::class)->needsWantsSavings(engineFor($this->ws, '2026-11-25', '2026-11'), '2026-11', '2026-11', 'CAD');
    expect($nws['needs'])->toBe(['planned' => '37.50', 'actual' => '37.50', 'guide' => 50])
        ->and($nws['wants'])->toBe(['planned' => '12.50', 'actual' => '15.00', 'guide' => 30])
        ->and($nws['savings']['planned'])->toBe('10.00');
});

it('provisions yearly bills monthly, keeps a reserve and warns before the due month', function () {
    $insurance = makeCategory($this->ws, 'Car insurance', ['annual_target' => '1200', 'due_month' => 1]);
    $funds = collect(app(PlannerInsights::class)->sinkingFunds($this->ws, CarbonImmutable::parse('2026-11-01')));
    $f = $funds->firstWhere(fn ($x) => $x['category']->id === $insurance->id);
    // Due in January: 1200 over the 3 months Nov–Jan = 400 a month; reserve = 2 months × 100 provisioned.
    expect($f['monthly'])->toBe('400.00')->and($f['due'])->toBe('2027-01')->and($f['alert'])->toBeTrue();

    $this->actingAs($this->owner)->get(route('workspace.planning', [$this->ws, 'month' => '2026-11']))->assertSee('data-testid="sinking-funds"', false);
    $this->get(route('workspace.dashboard', $this->ws))->assertSee('data-testid="sinking-alert"', false);

    // Round 5: an annual amount without a due month is only an indication (planned month by month), not a yearly bill.
    $plain = makeCategory($this->ws, 'Gifts', ['annual_target' => '600']);
    $g = collect(app(PlannerInsights::class)->sinkingFunds($this->ws, CarbonImmutable::parse('2026-11-01')))->firstWhere(fn ($x) => $x['category']->id === $plain->id);
    expect($g)->toBeNull();
});

it('warns when a goal is behind schedule', function () {
    $this->goal->update(['target_amount' => '1200', 'target_date' => '2027-04-30', 'monthly_amount' => '100']);
    $behind = app(PlannerInsights::class)->goalsBehind($this->ws);
    expect($behind)->toHaveCount(1)->and($behind[0]['missing'])->toBe('100.00');   // 1200 over Nov–Apr (6 months) = 200 needed, 100 planned

    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertSee('data-testid="goal-behind"', false);
});

it('asks for savings in onboarding, before the expenses', function () {
    $ws = workspaceFor($this->owner, ['start_month' => '2026-11-01']);
    $this->actingAs($this->owner)->get(route('workspace.onboarding', $ws))->assertSeeInOrder([__('dashboard.onboarding.q1'), __('planner.onboarding_savings_q'), __('dashboard.onboarding.q2')]);
    $this->post(route('workspace.onboarding.store', $ws), ['income_frequency' => 'monthly', 'income_amount' => '3000', 'income_date' => '2026-11-25', 'savings_amount' => '300'])->assertSessionHasNoErrors();

    expect(engineFor($ws, '2026-11-25', '2027-06')->month('2027-05')->plannedSavings)->toBe('300.00');
});

it('offers job loss, birth and mortgage renewal what-ifs', function () {
    $this->actingAs($this->owner)->post(route('workspace.whatif.store', $this->ws), ['template' => 'birth', 'start_month' => '2027-03', 'horizon_months' => 12])->assertRedirect();
    $scenario = Scenario::query()->latest('id')->first();
    expect($scenario->name)->toBe('A birth')
        ->and(ScenarioChange::query()->where('scenario_id', $scenario->id)->count())->toBe(3)
        ->and(ScenarioChange::query()->where('scenario_id', $scenario->id)->where('one_time', true)->count())->toBe(1);

    foreach (['job_loss', 'mortgage_renewal'] as $t) {
        $this->post(route('workspace.whatif.store', $this->ws), ['template' => $t, 'start_month' => '2027-03', 'horizon_months' => 12])->assertRedirect();
    }
    $this->get(route('workspace.whatif', $this->ws))->assertSee('A job loss')->assertSee('A mortgage renewal');
});
