<?php

use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Shared\Tenancy\CurrentWorkspace;

beforeEach(function () {
    $this->owner = User::factory()->create(['locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['start_month' => now()->startOfMonth()->toDateString()]);
    app(CurrentWorkspace::class)->set($this->ws);
    $this->actingAs($this->owner);
    $this->make = fn (array $extra = []) => app(GoalService::class)->create($this->ws, $this->owner, array_merge(['name' => 'House', 'target_amount' => '10000.00'], $extra));
    $this->planned = fn (string $offset = '') => engineFor($this->ws, now()->toDateString())->month($offset ?: now()->format('Y-m'))->plannedSavings;
});

it('plans a monthly contribution once a month whatever the pay frequency', function () {
    $this->post(route('workspace.income.store', $this->ws), ['name' => 'Pay', 'frequency' => 'biweekly', 'amount' => '2500', 'anchor_date' => now()->startOfMonth()->toDateString()])->assertSessionHasNoErrors();
    ($this->make)(['monthly_amount' => '2000.00']);
    expect(($this->planned)())->toBe('2000.00')
        ->and(($this->planned)(now()->startOfMonth()->addMonth()->format('Y-m')))->toBe('2000.00');
});

it('replaces an amount typed by hand in Planning instead of adding to it', function () {
    $goal = ($this->make)();
    planLine($this->ws, $goal, now()->format('Y-m'), '2000.00');
    expect(($this->planned)())->toBe('2000.00');
    $this->put(route('workspace.goals.update', [$this->ws, $goal]), ['name' => 'House', 'target_amount' => '10000', 'monthly_amount' => '2000'])->assertSessionHasNoErrors();
    expect(($this->planned)())->toBe('2000.00'); // was 4,000.00
});

it('shows where the planned savings come from', function () {
    ($this->make)(['monthly_amount' => '2000.00']);
    ($this->make)(['name' => 'General savings', 'monthly_amount' => '2000.00']);
    $this->get(route('workspace.goals', $this->ws))->assertOk()->assertSee('data-testid="monthly-savings"', false)->assertSee('4,000.00')->assertSee('2 goals');
});

it('corrects the amount already saved without moving the balance', function () {
    $goal = ($this->make)(['initial_amount' => '500.00']);
    $before = engineFor($this->ws, now()->toDateString())->month(now()->format('Y-m'))->actualClosing;
    $this->put(route('workspace.goals.initial', [$this->ws, $goal]), ['initial_amount' => '1250,50'])->assertSessionHasNoErrors();
    expect(app(GoalService::class)->saved($goal))->toBe('1250.50')
        ->and($goal->movements()->where('type', 'initial')->count())->toBe(1)
        ->and(engineFor($this->ws, now()->toDateString())->month(now()->format('Y-m'))->actualClosing)->toBe($before);
    $this->put(route('workspace.goals.initial', [$this->ws, $goal]), ['initial_amount' => '0'])->assertSessionHasNoErrors();
    expect(app(GoalService::class)->saved($goal))->toBe('0.00');
});

it('never lets a correction make the savings negative', function () {
    $goal = ($this->make)(['initial_amount' => '500.00']);
    $service = app(GoalService::class);
    $service->movement($this->ws, $goal, $this->owner, GoalMovement::WITHDRAWAL, '400.00', now()->toDateString());
    $this->put(route('workspace.goals.initial', [$this->ws, $goal]), ['initial_amount' => '100'])->assertSessionHasErrors('initial_amount');
    expect($service->saved($goal))->toBe('100.00');
});

it('deletes a goal created by mistake, with its plan', function () {
    $goal = ($this->make)(['monthly_amount' => '300.00', 'initial_amount' => '50.00']);
    $this->get(route('workspace.goals.show', [$this->ws, $goal]))->assertOk()->assertSee('data-testid="goal-delete"', false);
    $this->delete(route('workspace.goals.destroy', [$this->ws, $goal]))->assertRedirect(route('workspace.goals', $this->ws));
    expect(Goal::query()->count())->toBe(0)->and(PlanEntry::query()->where('kind', 'savings')->count())->toBe(0)
        ->and(($this->planned)())->toBe('0.00');
});

it('archives instead of deleting once money has moved, and resumes', function () {
    $goal = ($this->make)(['name' => 'Zanzibar', 'monthly_amount' => '300.00']);
    $mv = app(GoalService::class)->movement($this->ws, $goal, $this->owner, GoalMovement::CONTRIBUTION, '100.00', now()->toDateString());
    $this->delete(route('workspace.goals.destroy', [$this->ws, $goal]))->assertSessionHasErrors('goal');

    $this->post(route('workspace.goals.status', [$this->ws, $goal]), ['status' => 'archived'])->assertSessionHasNoErrors();
    $next = now()->startOfMonth()->addMonth()->format('Y-m');
    expect(($this->planned)($next))->toBe('0.00');
    $this->get(route('workspace.goals', $this->ws))->assertOk()->assertSee('data-testid="archived-goals"', false);
    $this->get(route('workspace.planning', $this->ws))->assertOk()->assertDontSee('Zanzibar');

    $this->post(route('workspace.goals.status', [$this->ws, $goal]), ['status' => 'active']);
    expect(($this->planned)($next))->toBe('300.00');

    $this->delete(route('workspace.goals.movements.destroy', [$this->ws, $goal, $mv]))->assertSessionHasNoErrors();
    $this->delete(route('workspace.goals.destroy', [$this->ws, $goal]))->assertSessionHasNoErrors();
    expect(Goal::query()->count())->toBe(0);
});

it('gives each goal a state for its colour', function (array $attrs, string $state) {
    $goal = ($this->make)($attrs);
    if (isset($attrs['status'])) {
        $goal->update(['status' => $attrs['status']]);
    }
    $math = app(GoalService::class)->summary($goal, $this->ws)['math'];
    expect($goal->state($math))->toBe($state);
    $this->get(route('workspace.goals.show', [$this->ws, $goal]))->assertOk()->assertSee('data-state="'.$state.'"', false);
})->with([
    'in progress' => [[], 'active'],
    'late' => [['target_date' => '2099-01-01', 'monthly_amount' => '1.00'], 'late'],
    'on track' => [['target_date' => '2099-01-01', 'monthly_amount' => '500.00'], 'active'],
    'reached' => [['initial_amount' => '10000.00'], 'completed'],
    'paused' => [['status' => 'paused'], 'paused'],
    'archived' => [['status' => 'archived'], 'archived'],
]);

it('protects goal deletion and correction like every plan change', function () {
    $goal = ($this->make)();
    $this->actingAs(User::factory()->create())->delete(route('workspace.goals.destroy', [$this->ws, $goal]))->assertNotFound();
    $this->put(route('workspace.goals.initial', [$this->ws, $goal]), ['initial_amount' => '1'])->assertNotFound();
});
