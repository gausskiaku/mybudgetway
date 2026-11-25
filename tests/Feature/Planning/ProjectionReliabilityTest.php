<?php

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\PlanRevision;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Planning\Services\RecurringGenerator;
use Carbon\CarbonImmutable;

/*
| Round 3, findings 3 (onboarding horizon) and 5 (recurring double counting).
| Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00'));
    $this->owner = User::factory()->create();
    $this->ws = workspaceFor($this->owner, ['type' => 'personal', 'start_month' => '2026-11-01', 'opening_balance' => '0']);
    $this->housing = makeCategory($this->ws, 'Housing');
    $this->food = makeCategory($this->ws, 'Groceries');
});

function onboard($test, array $spend, string $income = '2800'): void
{
    $test->actingAs($test->owner)->post(route('workspace.onboarding.store', $test->ws), [
        'income_name' => 'Salary', 'income_amount' => $income, 'income_frequency' => 'monthly', 'income_date' => '2026-11-25',
        'spend' => $spend,
    ])->assertSessionHasNoErrors();
}

it('finding 3: after onboarding, each of the next 24 months has income and expenses', function () {
    onboard($this, [$this->housing->public_id => '900', $this->food->public_id => '400']);

    $r = engineFor($this->ws, '2026-11-24', '2028-11');
    for ($m = CarbonImmutable::parse('2026-11-01'), $i = 0; $i < 24; $i++, $m = $m->addMonth()) {
        $month = $r->month($m->format('Y-m'));
        expect($month->plannedIncome)->toBe('2800.00', $m->format('Y-m'))
            ->and($month->plannedExpenses)->toBe('1300.00', $m->format('Y-m'));
    }

    // Open-ended recurring items, like the Recurring module.
    expect(RecurringRule::query()->where('kind', 'expense')->whereNull('end_date')->count())->toBe(2);
});

it('finding 3: the scheduler extends the onboarding lines beyond the horizon', function () {
    onboard($this, [$this->housing->public_id => '900']);

    $this->travelTo(CarbonImmutable::parse('2027-06-02 03:00:00'));
    $this->artisan('mybudgetway:recurring')->assertSuccessful();

    $r = engineFor($this->ws, '2027-06-02', '2029-06');
    expect($r->month('2029-05')->plannedExpenses)->toBe('900.00')
        ->and($r->month('2029-05')->plannedIncome)->toBe('2800.00');
});

it('finding 3/5: running the onboarding again never duplicates lines', function () {
    onboard($this, [$this->housing->public_id => '900']);
    onboard($this, [$this->housing->public_id => '950']);

    expect(RecurringRule::query()->where('kind', 'expense')->count())->toBe(1)
        ->and(RecurringRule::query()->where('kind', 'income')->count())->toBe(1);
    $r = engineFor($this->ws, '2026-11-24', '2027-12');
    expect($r->month('2027-03')->plannedExpenses)->toBe('950.00')
        ->and($r->month('2027-03')->plannedIncome)->toBe('2800.00');
});

function manualHousing($test, string $amount = '900'): void
{
    foreach (['2026-11', '2026-12', '2027-01'] as $m) {
        planLine($test->ws, $test->housing, $m, $amount);
    }
}

function rentRule(array $extra = []): array
{
    return array_merge(['kind' => 'expense', 'label' => 'Rent', 'amount' => '900', 'frequency' => 'monthly', 'anchor_date' => '2026-12-01'], $extra);
}

it('finding 5: asks before adding a recurring item on top of an already planned line', function () {
    manualHousing($this);

    $this->actingAs($this->owner)->post(route('workspace.recurring.store', $this->ws), rentRule(['target' => $this->housing->public_id]))
        ->assertSessionHas('recurring_conflict');
    expect(RecurringRule::count())->toBe(0);

    $this->actingAs($this->owner)->get(route('workspace.recurring', $this->ws))
        ->assertSee('data-testid="recurring-conflict"', false)->assertSee(__('recurring.replace'))->assertSee(__('recurring.add_on_top'));
});

it('finding 5: "replace" makes the recurring item the planned amount (no double rent)', function () {
    manualHousing($this);

    $this->actingAs($this->owner)->post(route('workspace.recurring.store', $this->ws), rentRule(['target' => $this->housing->public_id, 'existing' => 'replace']))
        ->assertSessionHasNoErrors();

    $r = engineFor($this->ws, '2026-11-24', '2027-06');
    expect($r->month('2026-11')->plannedExpenses)->toBe('900.00')   // before the rule: manual kept
        ->and($r->month('2026-12')->plannedExpenses)->toBe('900.00')
        ->and($r->month('2027-01')->plannedExpenses)->toBe('900.00')
        ->and($r->month('2027-05')->plannedExpenses)->toBe('900.00');
    // The replaced manual entries left a revision.
    expect(PlanRevision::query()->where('source', 'recurring')->whereNull('new_amount')->count())->toBe(2);
});

it('finding 5: "add on top" keeps both amounts', function () {
    manualHousing($this);

    $this->actingAs($this->owner)->post(route('workspace.recurring.store', $this->ws), rentRule(['target' => $this->housing->public_id, 'existing' => 'add']))
        ->assertSessionHasNoErrors();

    $r = engineFor($this->ws, '2026-11-24', '2027-06');
    expect($r->month('2026-12')->plannedExpenses)->toBe('1800.00')
        ->and($r->month('2027-01')->plannedExpenses)->toBe('1800.00')
        ->and($r->month('2027-02')->plannedExpenses)->toBe('900.00');
});

it('finding 5: the onboarding line is replaced, not doubled, by a recurring rent', function () {
    onboard($this, [$this->housing->public_id => '900']);

    // Onboarding lines are already recurring items: a second rule on the same line still asks.
    $this->actingAs($this->owner)->post(route('workspace.recurring.store', $this->ws), rentRule(['target' => $this->housing->public_id]));
    $r = engineFor($this->ws, '2026-11-24', '2027-06');
    expect($r->month('2026-12')->plannedExpenses)->toBe('900.00');
});

it('finding 5: editing a rule asks too, and generation is idempotent per rule and month', function () {
    $this->actingAs($this->owner)->post(route('workspace.recurring.store', $this->ws), rentRule(['target' => $this->housing->public_id]))->assertSessionHasNoErrors();
    $rule = RecurringRule::sole();
    app(PlanningService::class)->writeManual($this->ws, 'expense', $this->housing, CarbonImmutable::parse('2027-02-01'), '50');

    $this->actingAs($this->owner)->put(route('workspace.recurring.update', [$this->ws, $rule]), ['amount' => '950', 'frequency' => 'monthly'])
        ->assertSessionHas('recurring_conflict');
    expect((string) $rule->fresh()->amount)->toBe('900.00');
    $this->actingAs($this->owner)->put(route('workspace.recurring.update', [$this->ws, $rule]), ['amount' => '950', 'frequency' => 'monthly', 'existing' => 'replace'])
        ->assertSessionHasNoErrors();
    expect(engineFor($this->ws, '2026-11-24', '2027-06')->month('2027-02')->plannedExpenses)->toBe('950.00');

    $before = PlanEntry::query()->withoutGlobalScopes()->count();
    app(RecurringGenerator::class)->generate($rule->fresh());
    app(RecurringGenerator::class)->extendAll();
    expect(PlanEntry::query()->withoutGlobalScopes()->count())->toBe($before);
    $perMonth = PlanEntry::query()->withoutGlobalScopes()->where('recurring_rule_id', $rule->id)
        ->selectRaw('month, COUNT(*) as n')->groupBy('month')->pluck('n')->max();
    expect($perMonth)->toBe(1);
});

it('finding 16: a personal space has no "shared" choice; rules belong to the owner', function () {
    $html = $this->actingAs($this->owner)->get(route('workspace.recurring', $this->ws))->getContent();
    expect($html)->not->toContain('id="rr_member"');

    $this->actingAs($this->owner)->post(route('workspace.recurring.store', $this->ws), rentRule(['target' => $this->food->public_id, 'member' => 'shared']))->assertSessionHasNoErrors();
    expect(RecurringRule::sole()->member_id)->toBe($this->owner->id);
});
