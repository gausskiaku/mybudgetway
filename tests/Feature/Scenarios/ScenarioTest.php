<?php

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\PlanRevision;
use App\Modules\Scenarios\Livewire\ScenarioBuilder;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Scenarios\Models\ScenarioChange;
use App\Modules\Scenarios\Services\ScenarioService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
    $this->owner = User::factory()->create();
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01', 'opening_balance' => '1000']);
    $this->rent = makeCategory($this->ws, 'Rent');
    $this->food = makeCategory($this->ws, 'Food');
    $this->salary = makeIncomeSource($this->ws, 'Salary');
    foreach (['2027-01', '2027-02', '2027-03', '2027-04', '2027-05', '2027-06', '2027-07', '2027-08', '2027-09', '2027-10', '2027-11', '2027-12', '2028-01', '2028-02'] as $m) {
        planLine($this->ws, $this->rent, $m, '1500');
        planLine($this->ws, $this->food, $m, '600');
        planLine($this->ws, $this->salary, $m, '3000');
    }
    spend($this->ws, $this->food, '250', '2027-03-04');
    $this->scenario = makeFor($this->ws, Scenario::class, ['name' => 'Move', 'start_month' => '2027-03-01', 'horizon_months' => 12, 'status' => 'draft']);
});

function addChange($test, array $attrs): ScenarioChange
{
    return makeFor($test->ws, ScenarioChange::class, array_merge(['scenario_id' => $test->scenario->id, 'start_month' => '2027-03-01', 'one_time' => false], $attrs));
}

it('gives exactly the engine projection for an empty scenario', function () {
    $cmp = app(ScenarioService::class)->compare($this->ws->fresh(), $this->scenario->fresh());
    $engine = engineFor($this->ws, '2027-03-10', '2028-02');

    foreach ($cmp['rows'] as $row) {
        expect($row['scenario_closing'])->toBe($engine->month($row['month'])->projectedClosing)
            ->and($row['base_closing'])->toBe($engine->month($row['month'])->projectedClosing)
            ->and($row['delta'])->toBe('0.00');
    }
    expect(count($cmp['rows']))->toBe(12);
});

it('applies set, percent, new expense, one-time and income changes through the same engine', function () {
    addChange($this, ['target_type' => 'category', 'target_id' => $this->rent->id, 'mode' => 'set', 'amount' => '1800', 'start_month' => '2027-05-01']);
    addChange($this, ['target_type' => 'category', 'target_id' => $this->food->id, 'mode' => 'percent', 'amount' => '-10']);
    addChange($this, ['target_type' => 'income_source', 'target_id' => $this->salary->id, 'mode' => 'percent', 'amount' => '5', 'start_month' => '2027-07-01']);
    addChange($this, ['target_type' => 'new_expense', 'new_line_name' => 'Moving truck', 'mode' => 'set', 'amount' => '700', 'start_month' => '2027-04-01', 'one_time' => true]);

    $cmp = app(ScenarioService::class)->compare($this->ws->fresh(), $this->scenario->fresh()->load('changes'));
    $rows = collect($cmp['rows'])->keyBy('month');

    // March: food 600 → 540 (−60) → +60 vs base
    expect($rows['2027-03']['delta'])->toBe('60.00');
    // April: food +60 again, one-time −700 → cumulative 60 + 60 − 700 = −580
    expect($rows['2027-04']['delta'])->toBe('-580.00');
    // May: rent +300 (worse), food +60 → −580 − 240 = −820
    expect($rows['2027-05']['delta'])->toBe('-820.00');
    // July: salary +5 % = +150 → monthly −300 + 60 + 150 = −90
    expect($rows['2027-07']['delta'])->toBe(
        BigDecimal::of($rows['2027-06']['delta'])->minus('90')->toScale(2)->__toString()
    );
});

it('keeps a scenario valid when the real plan changes later (deltas, not a copy)', function () {
    addChange($this, ['target_type' => 'category', 'target_id' => $this->food->id, 'mode' => 'add', 'amount' => '100']);
    $before = app(ScenarioService::class)->compare($this->ws->fresh(), $this->scenario->fresh()->load('changes'));

    planLine($this->ws, $this->food, '2027-06', '800'); // real plan changes
    $after = app(ScenarioService::class)->compare($this->ws->fresh(), $this->scenario->fresh()->load('changes'));

    $june = collect($after['rows'])->firstWhere('month', '2027-06');
    expect($june['delta'])->toBe(collect($before['rows'])->firstWhere('month', '2027-06')['delta']); // still −100/month
});

it('shows the exact diff and applies it without touching transactions', function () {
    addChange($this, ['target_type' => 'category', 'target_id' => $this->rent->id, 'mode' => 'set', 'amount' => '1800', 'start_month' => '2027-04-01', 'end_month' => '2027-05-01']);
    addChange($this, ['target_type' => 'new_expense', 'new_line_name' => 'Car loan', 'mode' => 'set', 'amount' => '350', 'start_month' => '2027-06-01', 'end_month' => '2027-07-01']);
    $txBefore = Transaction::query()->withoutGlobalScopes()->get()->toArray();

    $this->actingAs($this->owner)->get(route('workspace.whatif.preview', [$this->ws, $this->scenario]))
        ->assertOk()->assertSee('Rent')->assertSee('Car loan')->assertSee('1,800.00');

    $this->actingAs($this->owner)->post(route('workspace.whatif.apply', [$this->ws, $this->scenario]), [])->assertSessionHasErrors('confirm');
    $this->actingAs($this->owner)->post(route('workspace.whatif.apply', [$this->ws, $this->scenario]), ['confirm' => '1'])->assertRedirect();

    $r = engineFor($this->ws, '2027-03-10', '2027-12');
    expect($r->month('2027-04')->categories[(string) $this->rent->id]->planned)->toBe('1800.00')
        ->and($r->month('2027-06')->categories[(string) $this->rent->id]->planned)->toBe('1500.00')
        ->and($r->month('2027-06')->plannedExpenses)->toBe('2450.00')
        ->and($this->scenario->fresh()->status)->toBe('applied')
        ->and(PlanRevision::query()->withoutGlobalScopes()->where('source', 'scenario')->where('scenario_id', $this->scenario->id)->count())->toBe(4)
        ->and(Transaction::query()->withoutGlobalScopes()->get()->toArray())->toBe($txBefore);
});

it('builds a scenario live with Livewire and refuses edits without plan rights', function () {
    $this->actingAs($this->owner);

    Livewire::test(ScenarioBuilder::class, ['workspace' => $this->ws, 'scenario' => $this->scenario])
        ->set('targetType', 'category')
        ->set('target', $this->food->public_id)
        ->set('mode', 'add')
        ->set('amount', '-100')
        ->call('addChange')
        ->assertHasNoErrors()
        ->assertSee('Food');

    expect(ScenarioChange::query()->withoutGlobalScopes()->sole()->amount)->toBe('-100.00');

    $change = ScenarioChange::query()->withoutGlobalScopes()->sole();
    Livewire::test(ScenarioBuilder::class, ['workspace' => $this->ws, 'scenario' => $this->scenario])
        ->call('updateAmount', $change->public_id, '-150')
        ->call('removeChange', $change->public_id);
    expect(ScenarioChange::query()->withoutGlobalScopes()->count())->toBe(0);

    $this->ws->update(['members_can_edit_plan' => false]);
    $member = addMember($this->ws, 'member');
    $this->actingAs($member);
    Livewire::test(ScenarioBuilder::class, ['workspace' => $this->ws, 'scenario' => $this->scenario])
        ->set('target', $this->food->public_id)->set('amount', '10')
        ->call('addChange')->assertForbidden();
});

it('uses templates, compares up to three scenarios, duplicates and deletes', function () {
    $this->actingAs($this->owner)->post(route('workspace.whatif.store', $this->ws), [
        'name' => 'New car', 'start_month' => '2027-04', 'horizon_months' => 6, 'template' => 'new_car',
    ])->assertRedirect();
    $car = Scenario::query()->withoutGlobalScopes()->where('name', 'New car')->sole();

    $this->actingAs($this->owner)->get(route('workspace.whatif.show', [$this->ws, $car, 'template' => 'new_car']))
        ->assertOk()->assertSeeLivewire('scenario-builder');

    $this->actingAs($this->owner)->get(route('workspace.whatif.compare', [$this->ws, 'ids' => [$this->scenario->public_id, $car->public_id]]))
        ->assertOk()->assertSee('Move')->assertSee('New car');

    $this->actingAs($this->owner)->post(route('workspace.whatif.duplicate', [$this->ws, $car]))->assertRedirect();
    expect(Scenario::query()->withoutGlobalScopes()->count())->toBe(3);

    $this->actingAs($this->owner)->delete(route('workspace.whatif.destroy', [$this->ws, $car]))->assertRedirect();
    expect(Scenario::query()->withoutGlobalScopes()->count())->toBe(2);
});

it('keeps scenarios inside their workspace', function () {
    $stranger = User::factory()->create();
    $strangerWs = workspaceFor($stranger);

    $this->actingAs($stranger)->get(route('workspace.whatif.show', [$this->ws, $this->scenario]))->assertNotFound();
    $this->actingAs($stranger)->get(route('workspace.whatif.show', [$strangerWs, $this->scenario]))->assertNotFound();
    $this->actingAs($this->owner)->get(route('workspace.whatif', $this->ws))->assertOk()->assertSee('Move');
});
