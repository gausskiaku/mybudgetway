<?php

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Scenarios\Models\ScenarioChange;
use Carbon\CarbonImmutable;

/*
| Round 3, finding 27: applying an open-ended change updates the recurring
| item itself (split), so months after the horizon keep the new amount.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    $this->owner = User::factory()->create();
    $this->ws = workspaceFor($this->owner, ['start_month' => '2026-11-01', 'opening_balance' => '0']);
    $this->salary = makeIncomeSource($this->ws, 'Salary');
    $this->rent = makeCategory($this->ws, 'Housing');
    $this->rule = makeFor($this->ws, RecurringRule::class, [
        'kind' => 'income', 'income_source_id' => $this->salary->id, 'amount' => '2800', 'frequency' => 'monthly',
        'interval' => 1, 'anchor_date' => '2026-11-25',
    ]);
    app(RecurringGenerator::class)->generate($this->rule);
    $this->paid = earn($this->ws, '2800', '2026-11-25');
    $this->scenario = makeFor($this->ws, Scenario::class, ['name' => 'Raise 2027', 'start_month' => '2027-01-01', 'horizon_months' => 12, 'status' => 'draft']);
});

function raise($test, array $attrs = []): ScenarioChange
{
    return makeFor($test->ws, ScenarioChange::class, array_merge([
        'scenario_id' => $test->scenario->id, 'target_type' => 'income_source', 'target_id' => $test->salary->id,
        'mode' => 'percent', 'amount' => '5', 'start_month' => '2027-01-01', 'end_month' => null, 'one_time' => false,
    ], $attrs));
}

function applyScenario($test): void
{
    $test->actingAs($test->owner)->post(route('workspace.whatif.apply', [$test->ws, $test->scenario]), ['confirm' => '1'])->assertRedirect();
}

it('finding 27: an open-ended raise updates the recurring rule, beyond the horizon too', function () {
    raise($this);

    // The preview lists the rule change.
    $this->actingAs($this->owner)->get(route('workspace.whatif.preview', [$this->ws, $this->scenario]))
        ->assertSee('data-testid="rule-changes"', false)->assertSee('Salary');

    applyScenario($this);

    $r = engineFor($this->ws, '2026-11-25', '2028-10');
    expect($r->month('2026-12')->plannedIncome)->toBe('2800.00')   // before the start: unchanged
        ->and($r->month('2027-01')->plannedIncome)->toBe('2940.00')
        ->and($r->month('2027-10')->plannedIncome)->toBe('2940.00')
        ->and($r->month('2027-11')->plannedIncome)->toBe('2940.00') // first month after the horizon
        ->and($r->month('2028-10')->plannedIncome)->toBe('2940.00');

    // The rule was split: old amount until December, new amount from January.
    $rules = RecurringRule::query()->orderBy('id')->get();
    expect($rules)->toHaveCount(2)
        ->and($rules[0]->end_date->toDateString())->toBe('2026-12-31')
        ->and((string) $rules[1]->amount)->toBe('2940.00')
        ->and($rules[1]->anchor_date->toDateString())->toBe('2027-01-25')
        ->and($rules[1]->end_date)->toBeNull();

    // Transactions are never touched.
    expect(Transaction::query()->sole()->amount)->toBe('2800.00');
});

it('finding 27: a scheduler extension run keeps the new amount', function () {
    raise($this);
    applyScenario($this);

    $this->travelTo(CarbonImmutable::parse('2027-12-02 03:00:00'));
    $this->artisan('mybudgetway:recurring')->assertSuccessful();

    $r = engineFor($this->ws, '2027-12-02', '2029-11');
    expect($r->month('2029-06')->plannedIncome)->toBe('2940.00')
        ->and($r->month('2029-11')->plannedIncome)->toBe('2940.00');
});

it('finding 27: a change with an end month only alters those months', function () {
    raise($this, ['end_month' => '2027-03-01']);
    applyScenario($this);

    $r = engineFor($this->ws, '2026-11-25', '2027-12');
    expect($r->month('2027-02')->plannedIncome)->toBe('2940.00')
        ->and($r->month('2027-04')->plannedIncome)->toBe('2800.00');
    expect(RecurringRule::count())->toBe(1)->and((string) RecurringRule::sole()->amount)->toBe('2800.00');
});

it('finding 27: a fixed new rent on a recurring line updates the rule', function () {
    $rentRule = makeFor($this->ws, RecurringRule::class, [
        'kind' => 'expense', 'category_id' => $this->rent->id, 'amount' => '900', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2026-11-01',
    ]);
    app(RecurringGenerator::class)->generate($rentRule);
    makeFor($this->ws, ScenarioChange::class, [
        'scenario_id' => $this->scenario->id, 'target_type' => 'category', 'target_id' => $this->rent->id,
        'mode' => 'set', 'amount' => '1100', 'start_month' => '2027-01-01', 'one_time' => false,
    ]);
    applyScenario($this);

    $r = engineFor($this->ws, '2026-11-25', '2028-12');
    expect($r->month('2026-12')->plannedExpenses)->toBe('900.00')
        ->and($r->month('2027-06')->plannedExpenses)->toBe('1100.00')
        ->and($r->month('2028-11')->plannedExpenses)->toBe('1100.00');
});
