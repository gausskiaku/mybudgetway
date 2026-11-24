<?php

use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\RecurringGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
    $this->owner = User::factory()->create();
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01']);
});

it('case 18: contributions lower the available balance but are never spending', function () {
    $this->actingAs($this->owner)->post(route('workspace.goals.store', $this->ws), [
        'name' => 'Emergency fund', 'target_amount' => '6000', 'initial_amount' => '1000', 'monthly_amount' => '500',
    ])->assertRedirect();

    $goal = Goal::query()->withoutGlobalScopes()->sole();

    $this->actingAs($this->owner)->post(route('workspace.goals.movements.store', [$this->ws, $goal]), [
        'type' => 'contribution', 'amount' => '500', 'occurred_on' => '2027-03-05',
    ])->assertSessionHasNoErrors();

    $m = engineFor($this->ws, '2027-03-10')->month('2027-03');
    expect($m->plannedSavings)->toBe('500.00')       // monthly plan generated from the goal
        ->and($m->actualSavings)->toBe('500.00')       // the initial 1000 is not counted
        ->and($m->actualExpenses)->toBe('0.00')
        ->and($m->actualClosing)->toBe('-500.00');

    $summary = app(GoalService::class)->summary($goal, $this->ws);
    // saved 1500 of 6000; 4500 / 500 = 9 months from March 2027 → November 2027
    expect($summary['math']['saved'])->toBe('1500.00')
        ->and($summary['math']['progress_pct'])->toBe('25.00')
        ->and($summary['math']['months_needed'])->toBe(9)
        ->and($summary['math']['eta_month'])->toBe('2027-11');
});

it('records withdrawals and refuses to withdraw more than saved', function () {
    $goal = makeGoal($this->ws);
    makeFor($this->ws, GoalMovement::class, ['goal_id' => $goal->id, 'type' => 'contribution', 'amount' => '300', 'occurred_on' => '2027-03-01']);

    $this->actingAs($this->owner)->post(route('workspace.goals.movements.store', [$this->ws, $goal]), ['type' => 'withdrawal', 'amount' => '400', 'occurred_on' => '2027-03-02'])
        ->assertSessionHasErrors('amount');
    $this->actingAs($this->owner)->post(route('workspace.goals.movements.store', [$this->ws, $goal]), ['type' => 'withdrawal', 'amount' => '100', 'occurred_on' => '2027-03-02'])
        ->assertSessionHasNoErrors();

    expect(engineFor($this->ws, '2027-03-10')->month('2027-03')->actualSavings)->toBe('200.00');
});

it('pausing a goal removes its future contributions from the plan', function () {
    $this->actingAs($this->owner)->post(route('workspace.goals.store', $this->ws), ['name' => 'Trip', 'target_amount' => '3000', 'monthly_amount' => '250']);
    $goal = Goal::query()->withoutGlobalScopes()->sole();
    expect(engineFor($this->ws, '2027-03-10', '2027-12')->month('2027-08')->plannedSavings)->toBe('250.00');

    $this->actingAs($this->owner)->post(route('workspace.goals.status', [$this->ws, $goal]), ['status' => 'paused']);
    $r = engineFor($this->ws, '2027-03-10', '2027-12');
    expect($r->month('2027-08')->plannedSavings)->toBe('0.00')
        ->and($r->month('2027-03')->plannedSavings)->toBe('250.00'); // current month kept

    $this->actingAs($this->owner)->post(route('workspace.goals.status', [$this->ws, $goal]), ['status' => 'active']);
    expect(engineFor($this->ws, '2027-03-10', '2027-12')->month('2027-08')->plannedSavings)->toBe('250.00');
});

it('computes the project budget: items, who paid, funding and the not-financed gap', function () {
    $goal = makeGoal($this->ws, 'Wedding', ['target_amount' => '20000']);
    $partner = addMember($this->ws, 'member');

    $this->actingAs($this->owner)->post(route('workspace.goals.items.store', [$this->ws, $goal]), ['name' => 'Venue', 'planned_amount' => '8000', 'paid_amount' => '8500', 'paid_by' => $partner->public_id])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('workspace.goals.items.store', [$this->ws, $goal]), ['name' => 'Catering', 'planned_amount' => '7000'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('workspace.goals.funding.store', [$this->ws, $goal]), ['name' => 'Gift', 'amount' => '5000', 'status' => 'confirmed']);
    $this->actingAs($this->owner)->post(route('workspace.goals.funding.store', [$this->ws, $goal]), ['name' => 'Loan', 'amount' => '4000', 'status' => 'possible']);
    makeFor($this->ws, GoalMovement::class, ['goal_id' => $goal->id, 'type' => 'initial', 'amount' => '2000', 'occurred_on' => '2027-01-01']);

    $p = app(GoalService::class)->summary($goal, $this->ws)['project'];
    expect($p['cost'])->toBe('15000.00')
        ->and($p['over_budget'])->toBe('500.00')
        ->and($p['not_financed'])->toBe('8000.00')             // 15000 − 2000 saved − 5000 confirmed
        ->and($p['not_financed_if_possible'])->toBe('4000.00');

    $this->actingAs($this->owner)->get(route('workspace.goals.show', [$this->ws, $goal]))->assertOk()->assertSee('Venue')->assertSee($partner->name);
});

it('stores goal images privately and serves them to members only', function () {
    Storage::fake('local');
    $goal = makeGoal($this->ws);

    $this->actingAs($this->owner)->post(route('workspace.goals.image.store', [$this->ws, $goal]), [
        'image' => UploadedFile::fake()->image('house.png', 400, 300),
    ])->assertSessionHasNoErrors();

    $path = $goal->fresh()->image_path;
    expect($path)->toStartWith('goals/'.$this->ws->public_id.'/')->not->toContain('house');
    Storage::disk('local')->assertExists($path);

    $this->actingAs($this->owner)->get(route('workspace.goals.image', [$this->ws, $goal]))->assertOk();
    $this->actingAs(User::factory()->create())->get(route('workspace.goals.image', [$this->ws, $goal]))->assertNotFound();

    $this->actingAs($this->owner)->post(route('workspace.goals.image.store', [$this->ws, $goal]), [
        'image' => UploadedFile::fake()->create('script.php', 10, 'application/x-php'),
    ])->assertSessionHasErrors('image');
});

it('case 19: biweekly income creates 2 or 3 entries per month and generation is idempotent', function () {
    $salary = makeIncomeSource($this->ws);
    $rule = makeFor($this->ws, RecurringRule::class, [
        'kind' => 'income', 'income_source_id' => $salary->id, 'amount' => '1500.00',
        'frequency' => 'biweekly', 'interval' => 1, 'anchor_date' => '2027-01-01',
    ]);

    $generator = app(RecurringGenerator::class);
    $created = $generator->generate($rule, CarbonImmutable::parse('2027-12-31'));
    $again = $generator->generate($rule->fresh(), CarbonImmutable::parse('2027-12-31'));

    expect($created)->toBe(27)->and($again)->toBe(0);

    $perMonth = PlanEntry::query()->withoutGlobalScopes()->where('recurring_rule_id', $rule->id)->get()
        ->groupBy(fn ($e) => $e->month->format('Y-m'))->map->count();
    expect($perMonth->min())->toBe(2)->and($perMonth->max())->toBe(3)
        ->and($perMonth['2027-01'])->toBe(3)  // Jan 1, 15, 29
        ->and($perMonth['2027-07'])->toBe(3); // Jul 2, 16, 30

    $r = engineFor($this->ws, '2027-03-10', '2027-12');
    expect($r->month('2027-01')->plannedIncome)->toBe('4500.00')
        ->and($r->month('2027-02')->plannedIncome)->toBe('3000.00');

    // The scheduled command extends rules without duplicating.
    $this->artisan('mybudgetway:recurring')->assertSuccessful();
    expect(PlanEntry::query()->withoutGlobalScopes()->where('recurring_rule_id', $rule->id)->whereDate('month', '<=', '2027-12-01')->count())->toBe(27);
});

it('handles weekly, twice-monthly, monthly, quarterly and yearly rules', function (string $frequency, string $anchor, int $expectedIn2027) {
    $cat = makeCategory($this->ws, 'Bills');
    $rule = makeFor($this->ws, RecurringRule::class, [
        'kind' => 'expense', 'category_id' => $cat->id, 'amount' => '10.00',
        'frequency' => $frequency, 'interval' => 1, 'anchor_date' => $anchor,
    ]);
    expect(app(RecurringGenerator::class)->generate($rule, CarbonImmutable::parse('2027-12-31')))->toBe($expectedIn2027);
})->with([
    'weekly' => ['weekly', '2027-01-04', 52],
    'twice monthly' => ['twice_monthly', '2027-01-01', 24],
    'monthly on the 31st' => ['monthly', '2027-01-31', 12],
    'quarterly' => ['quarterly', '2027-02-15', 4],
    'yearly' => ['annual', '2027-06-01', 1],
]);

it('manages recurring items: change from this month on, pause, cancel; past months untouched', function () {
    $cat = makeCategory($this->ws, 'Internet');

    $this->actingAs($this->owner)->post(route('workspace.recurring.store', $this->ws), [
        'kind' => 'expense', 'target' => $cat->public_id, 'amount' => '60', 'frequency' => 'monthly', 'anchor_date' => '2027-01-15',
    ])->assertSessionHasNoErrors();
    $rule = RecurringRule::query()->withoutGlobalScopes()->sole();
    expect(engineFor($this->ws, '2027-03-10', '2027-12')->month('2027-01')->plannedExpenses)->toBe('60.00');

    $this->actingAs($this->owner)->put(route('workspace.recurring.update', [$this->ws, $rule]), ['amount' => '75', 'frequency' => 'monthly'])->assertSessionHasNoErrors();
    $r = engineFor($this->ws, '2027-03-10', '2027-12');
    expect($r->month('2027-02')->plannedExpenses)->toBe('60.00')
        ->and($r->month('2027-03')->plannedExpenses)->toBe('75.00')
        ->and($r->month('2027-12')->plannedExpenses)->toBe('75.00');

    $this->actingAs($this->owner)->post(route('workspace.recurring.pause', [$this->ws, $rule]));
    $r = engineFor($this->ws, '2027-03-10', '2027-12');
    expect($r->month('2027-03')->plannedExpenses)->toBe('75.00')->and($r->month('2027-04')->plannedExpenses)->toBe('0.00');

    $this->actingAs($this->owner)->post(route('workspace.recurring.pause', [$this->ws, $rule]));
    expect(engineFor($this->ws, '2027-03-10', '2027-12')->month('2027-04')->plannedExpenses)->toBe('75.00');

    $this->actingAs($this->owner)->delete(route('workspace.recurring.destroy', [$this->ws, $rule]));
    $r = engineFor($this->ws, '2027-03-10', '2027-12');
    expect($r->month('2027-01')->plannedExpenses)->toBe('60.00')->and($r->month('2027-06')->plannedExpenses)->toBe('0.00');

    // Planning a month that kept an entry from the cancelled rule still sums correctly.
    planLine($this->ws, $cat, '2027-02', '100');
    expect(engineFor($this->ws, '2027-03-10')->month('2027-02')->plannedExpenses)->toBe('100.00');
});

it('renders the goals and recurring pages', function () {
    $goal = makeGoal($this->ws);
    foreach ([route('workspace.goals', $this->ws), route('workspace.goals.show', [$this->ws, $goal]), route('workspace.recurring', $this->ws)] as $url) {
        $this->actingAs($this->owner)->get($url)->assertOk();
    }
    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertSee($goal->name);
});
