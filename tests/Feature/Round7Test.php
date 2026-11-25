<?php

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\RecurringGenerator;
use Carbon\CarbonImmutable;

/*
| Round 7 (user test round 5, 19/20). Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Sofia', 'locale' => 'fr']);
    $this->ws = workspaceFor($this->owner, ['type' => 'personal', 'start_month' => '2026-11-01', 'currency' => 'EUR']);
    $this->actingAs($this->owner);
});

it('#1 an income archived for a while is not listed at 0,00 during its pause', function () {
    $salary = makeIncomeSource($this->ws, 'Salaire');
    $prime = makeIncomeSource($this->ws, 'Prime');
    foreach ([[$salary, '2400'], [$prime, '350']] as [$source, $amount]) {
        $rule = makeFor($this->ws, RecurringRule::class, ['kind' => 'income', 'income_source_id' => $source->id, 'amount' => $amount, 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2026-11-20']);
        app(RecurringGenerator::class)->generate($rule);
    }
    // Archived from February, restored from May.
    $this->post(route('workspace.income.archive', [$this->ws, $prime]), ['month' => '2027-02'])->assertSessionHasNoErrors();
    $this->post(route('workspace.income.restore', [$this->ws, $prime]), ['month' => '2027-05', 'amount' => '350'])->assertSessionHasNoErrors();

    $incomeCard = function (string $month) {
        $html = $this->get(route('workspace.planning', [$this->ws, 'month' => $month]))->assertOk()->getContent();

        return substr($html, strpos($html, __('planning.manage_income')), 4000);
    };
    expect($incomeCard('2027-01'))->toContain('Prime')->toContain('Salaire');
    expect($incomeCard('2027-04'))->not->toContain('Prime')->toContain('Salaire');   // paused: hidden, not "0,00"
    expect($incomeCard('2027-05'))->toContain('Prime');
    expect(engineFor($this->ws, '2026-11-25', '2027-05')->month('2027-04')->plannedIncome)->toBe('2400.00');
});

it('#2 the goal tabs fit on a phone: one row of equal columns with short labels, none hidden', function () {
    $goal = makeGoal($this->ws, 'Vélo');
    $html = $this->get(route('workspace.goals.show', [$this->ws, $goal]))->assertOk()->getContent();
    $bar = substr($html, strpos($html, 'data-testid="goal-tabs"') - 300, 12000);
    expect($bar)->toContain('grid-template-columns: repeat(5, minmax(0, 1fr))')->not->toContain('overflow-x-auto');
    foreach (['Aperçu', 'Postes', 'Fonds', 'Activité', 'Réglages'] as $label) {
        expect($bar)->toContain('>'.$label.'</span>');
    }
    // Full names stay available (title) for clarity.
    expect($bar)->toContain('title="Financement"');
});

it('#3 browser findings: onboarding rows fit a phone, the retention table needs no sideways scroll', function () {
    makeCategory($this->ws, 'Logement');
    $html = $this->get(route('workspace.onboarding', $this->ws))->assertOk()->getContent();
    // A single column that cannot grow wider than the card (it overflowed by 60 px at 375 px).
    expect($html)->toContain('grid grid-cols-1 gap-3 sm:grid-cols-2')->toContain('w-20 shrink-0');

    $admin = User::factory()->platformAdmin()->create();
    $stats = $this->actingAs($admin)->get(route('admin.statistics'))->assertOk()->getContent();
    expect($stats)->toContain('data-testid="cohort-table"')->not->toContain('min-w-[30rem]');
});
