<?php

use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Household\Services\SplitService;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AccountService;
use App\Modules\Insights\Services\PlannerInsights;
use App\Modules\Ledger\Livewire\QuickAdd;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\AutoPayService;
use App\Modules\Ledger\Services\DueService;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use App\Modules\Workspaces\Services\WorkspaceService;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

/*
| The defects found by the financial planner's review, each with the figures
| of the review.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-12-10 09:00'));
    $this->owner = User::factory()->create(['locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01']);
    app(CurrentWorkspace::class)->set($this->ws);
    $this->actingAs($this->owner);
    $this->row = fn (string $ym = '2027-12', string $today = '2027-12-10') => engineFor($this->ws, $today, '2028-12')->month($ym);
    $this->close = fn (string $ym) => makeFor($this->ws, MonthClosure::class, ['month' => $ym.'-01', 'closed_at' => now(), 'closed_by' => $this->owner->id]);
    $this->review = fn (string $ym) => (bool) MonthClosure::query()->whereDate('month', $ym.'-01')->value('needs_review');
});

it('B1: counts the reserve of a yearly bill once in the projection', function () {
    $other = makeCategory($this->ws, 'Other');
    $bill = makeCategory($this->ws, 'Insurance', ['annual_target' => '1200.00', 'due_month' => 12, 'provision_from' => '2027-01-01']);
    $pay = makeIncomeSource($this->ws);
    foreach (range(1, 12) as $m) {
        $ym = sprintf('2027-%02d', $m);
        $entry = planLine($this->ws, $pay, $ym, '3000.00');
        planLine($this->ws, $other, $ym, '2500.00');
        if ($m < 12) {
            earn($this->ws, '3000.00', $ym.'-05', $entry);
            spend($this->ws, $other, '2500.00', $ym.'-06');
        }
    }
    planLine($this->ws, $bill, '2027-12', '1200.00');
    expect(($this->row)('2027-11')->actualClosing)->toBe('5500.00')
        ->and(($this->row)()->projectedClosing)->toBe('4800.00')
        // The plan agrees: it spread the same bill.
        ->and(($this->row)()->plannedClosing)->toBe('4800.00');
});

it('B2: money taken back from a goal is in the account again', function () {
    $this->ws->update(['opening_balance' => '2000.00', 'start_month' => '2027-12-01']);
    $goal = makeGoal($this->ws, 'Fund');
    planLine($this->ws, makeIncomeSource($this->ws), '2027-12', '3000.00');
    planLine($this->ws, makeCategory($this->ws, 'All'), '2027-12', '2500.00');
    planLine($this->ws, $goal, '2027-12', '300.00');
    spend($this->ws, makeCategory($this->ws, 'Repair'), '1000.00', '2027-12-09');
    $s = app(GoalService::class);
    $s->setInitial($this->ws->fresh(), $goal, $this->owner, '5000.00');
    $s->movement($this->ws->fresh(), $goal, $this->owner, GoalMovement::WITHDRAWAL, '1000.00', '2027-12-09');
    expect(($this->row)()->projectedClosing)->toBe('2200.00');
});

describe('B3: shared spending belongs to the people of its month', function () {
    beforeEach(function () {
        $this->travelTo(CarbonImmutable::parse('2027-03-10'));
        $this->a = $this->owner;
        $this->b = addMember($this->ws);
        $this->food = makeCategory($this->ws, 'Shared food');
        $this->balance = fn (User $u, string $ym) => app(SplitService::class)->cumulative($this->ws, $ym)['balances'][$u->public_id] ?? null;
    });

    it('an arrival does not reopen settled months', function () {
        spend($this->ws, $this->food, '200.00', '2027-03-02', null, ['paid_by' => $this->a->id]);
        app(SplitService::class)->settle($this->ws, $this->a, '2027-03');
        $this->travelTo(CarbonImmutable::parse('2027-06-05'));
        $c = addMember($this->ws);
        expect(($this->balance)($this->a, '2027-06'))->toBe('0.00')->and(($this->balance)($this->b, '2027-06'))->toBe('0.00')->and(($this->balance)($c, '2027-06'))->toBe('0.00');
        spend($this->ws, $this->food, '300.00', '2027-06-06', null, ['paid_by' => $this->a->id]);
        expect(($this->balance)($c, '2027-06'))->toBe('-100.00')->and(($this->balance)($this->a, '2027-06'))->toBe('200.00');
    });

    it('a departure leaves the debts as they were, and the person visible until even', function () {
        $c = addMember($this->ws);
        spend($this->ws, $this->food, '300.00', '2027-03-02', null, ['paid_by' => $this->a->id]);
        $this->travelTo(CarbonImmutable::parse('2027-05-02'));
        app(WorkspaceService::class)->removeMember($this->ws, WorkspaceMember::query()->where('user_id', $c->id)->sole());
        expect(($this->balance)($this->b, '2027-05'))->toBe('-100.00')->and(($this->balance)($c, '2027-05'))->toBe('-100.00');
        $this->actingAs($this->a)->get(route('workspace.household', $this->ws))->assertOk()->assertSee($c->name);
        // The month after, spending is shared between the two who stayed.
        $this->travelTo(CarbonImmutable::parse('2027-06-02'));
        spend($this->ws, $this->food, '100.00', '2027-06-01', null, ['paid_by' => $this->a->id]);
        expect(($this->balance)($this->b, '2027-06'))->toBe('-150.00')->and(($this->balance)($c, '2027-06'))->toBe('-100.00');
        expect(app(SplitService::class)->settle($this->ws, $this->a, '2027-06'))->toBe(2)
            ->and(($this->balance)($c, '2027-06'))->toBe('0.00');
    });

    it('a deleted then restored account finds its place again', function () {
        spend($this->ws, $this->food, '200.00', '2027-03-02', null, ['paid_by' => $this->a->id]);
        app(AccountService::class)->delete($this->b);
        expect(($this->balance)($this->b, '2027-03'))->toBe('-100.00');
        app(AccountService::class)->restore($this->b->fresh());
        expect(($this->balance)($this->b, '2027-03'))->toBe('-100.00');
    });

    it('I8: "all together" never makes anyone owe', function () {
        app(SplitService::class)->saveRule($this->ws, 'pool', []);
        earn($this->ws, '3000.00', '2027-03-05', null, ['member_id' => $this->a->id]);
        earn($this->ws, '2000.00', '2027-03-05', null, ['member_id' => $this->b->id]);
        expect(($this->balance)($this->b, '2027-03'))->toBe('0.00')->and(app(SplitService::class)->month($this->ws, '2027-03')['transfers'])->toBe([]);
        $this->actingAs($this->a)->get(route('workspace.household', $this->ws))->assertOk()->assertSee(__('household.modes.pool', [], 'en'));
    });
});

it('I1: a yearly bill that changes keeps its reserve and its past', function () {
    $this->travelTo(CarbonImmutable::parse('2027-10-05'));
    $bill = makeCategory($this->ws, 'Insurance', ['annual_target' => '1200.00', 'due_month' => 12, 'provision_from' => '2027-01-01']);
    $past = ($this->row)('2027-05', '2027-10-05')->plannedClosing;
    $this->put(route('workspace.categories.update', [$this->ws, $bill]), ['name' => 'Insurance', 'icon' => 'shield', 'color' => $bill->color, 'annual_target' => '1260', 'due_month' => 12])->assertSessionHasNoErrors();
    $oct = ($this->row)('2027-10', '2027-10-05')->provisionLines[(string) $bill->id];
    expect($oct['set_aside'])->toBe('120.00')->and($oct['reserve'])->toBe('1020.00')
        ->and(($this->row)('2027-12', '2027-10-05')->provisionLines[(string) $bill->id]['reserve'])->toBe('1260.00')
        ->and(($this->row)('2027-05', '2027-10-05')->plannedClosing)->toBe($past);
});

it('I2: an unpaid rent is still expected after an early closing', function () {
    $rent = makeCategory($this->ws, 'Rent');
    planLine($this->ws, $rent, '2027-11', '800.00');
    PlanEntry::query()->where('category_id', $rent->id)->sole()->forceFill(['unpaid_at' => now()])->save();
    ($this->close)('2027-12');
    expect(($this->row)()->projectedClosing)->toBe('0.00')->and(($this->row)('2028-01')->projectedClosing)->toBe('-800.00');
});

it('I3: restoring a late payment does not leave it owed', function () {
    $rent = makeCategory($this->ws, 'Rent');
    $rule = makeFor($this->ws, RecurringRule::class, ['kind' => 'expense', 'category_id' => $rent->id, 'amount' => '800.00', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2027-11-01', 'ask_confirm' => true]);
    app(RecurringGenerator::class)->generate($rule);
    $due = app(DueService::class);
    $entry = PlanEntry::query()->whereDate('month', '2027-11-01')->sole();
    $due->markUnpaid($this->ws, $entry);
    $tx = $due->settle($this->ws, $entry, $this->owner, '2027-12-05');
    app(TransactionService::class)->delete($tx);
    expect($due->unpaid($this->ws))->toHaveCount(1);
    app(TransactionService::class)->restore(Transaction::withTrashed()->find($tx->id));
    expect($due->unpaid($this->ws))->toHaveCount(0);
});

it('I4: one typed payment covers one weekly occurrence only', function () {
    $c = makeCategory($this->ws, 'Lessons');
    $rule = makeFor($this->ws, RecurringRule::class, ['kind' => 'expense', 'category_id' => $c->id, 'amount' => '50.00', 'frequency' => 'weekly', 'interval' => 1, 'anchor_date' => '2027-12-01', 'auto_pay' => true]);
    app(RecurringGenerator::class)->generate($rule);
    spend($this->ws, $c, '50.00', '2027-12-08');
    app(AutoPayService::class)->run(CarbonImmutable::parse('2027-12-31'));
    // 1, 8, 15, 22, 29 December: the 8th typed, four recorded.
    expect(Transaction::query()->where('is_auto', true)->orderBy('occurred_on')->get()->map(fn ($t) => $t->occurred_on->day)->all())->toBe([1, 15, 22, 29]);
});

it('I5: twice a month means two real days, February included', function (string $anchor, ?int $second, array $january, array $february) {
    $rule = new RecurringRule(['frequency' => 'twice_monthly', 'interval' => 1, 'anchor_date' => $anchor, 'second_day' => $second]);
    $days = fn (string $m) => array_map(fn ($d) => $d->day, app(RecurringGenerator::class)->occurrences($rule, CarbonImmutable::parse($m.'-01'), CarbonImmutable::parse($m.'-01')->endOfMonth()));
    expect($days('2028-01'))->toBe($january)->and($days('2027-02'))->toBe($february);
})->with([
    'the 1st' => ['2027-01-01', null, [1, 16], [1, 16]],
    'the 30th' => ['2027-01-30', null, [15, 30], [15, 28]],
    'the 15th and the last day' => ['2027-01-15', 31, [15, 31], [15, 28]],
    'the last day' => ['2027-01-31', null, [15, 31], [15, 28]],
]);

it('I5: the second pay day is typed with the income', function () {
    $this->post(route('workspace.income.store', $this->ws), ['name' => 'Pay', 'frequency' => 'twice_monthly', 'amount' => '1500', 'anchor_date' => '2027-12-10', 'second_day' => 25])->assertSessionHasNoErrors();
    expect(PlanEntry::query()->where('kind', 'income')->whereDate('month', '2028-02-01')->orderBy('expected_date')->get()->map(fn ($e) => $e->expected_date->day)->all())->toBe([10, 25]);
});

it('I6: the emergency fund does not shrink the month of the insurance', function () {
    $need = makeCategory($this->ws, 'Needs', ['is_essential' => true]);
    foreach (range(0, 11) as $i) {
        $m = CarbonImmutable::parse('2027-12-01')->addMonths($i)->format('Y-m');
        planLine($this->ws, $need, $m, $i === 0 ? '3200.00' : '2000.00');
    }
    $result = engineFor($this->ws, '2027-12-10', '2028-12');
    expect(app(PlannerInsights::class)->essentialMonthly($result, '2027-12'))->toBe('2100.00'); // 2,000 + 1,200 / 12
});

it('I7: a closed month that changes is always marked to review', function (string $case) {
    $c = makeCategory($this->ws, 'Food');
    $tx = spend($this->ws, $c, '10.00', '2027-11-05');
    $goal = makeGoal($this->ws);
    ($this->close)('2027-11');
    expect(($this->review)('2027-11'))->toBeFalse();
    match ($case) {
        'delete' => $this->delete(route('workspace.transactions.destroy', [$this->ws, $tx])),
        'move away' => $this->put(route('workspace.transactions.update', [$this->ws, $tx]), ['type' => 'expense', 'amount' => '10', 'occurred_on' => '2027-12-05', 'category' => $c->public_id]),
        'goal' => $this->post(route('workspace.goals.movements.store', [$this->ws, $goal]), ['type' => 'contribution', 'amount' => '5', 'occurred_on' => '2027-11-20']),
        'adjustment' => $this->post(route('workspace.planning.adjustments.store', $this->ws), ['month' => '2027-11', 'amount' => '5', 'reason' => 'x']),
    };
    expect(($this->review)('2027-11'))->toBeTrue();
})->with(['delete', 'move away', 'goal', 'adjustment']);

it('I9: no false alarm when a yearly bill is paid by its reserve', function () {
    planLine($this->ws, makeIncomeSource($this->ws), '2027-12', '3000.00');
    planLine($this->ws, makeCategory($this->ws, 'Other'), '2027-12', '2200.00');
    planLine($this->ws, makeCategory($this->ws, 'Insurance', ['annual_target' => '1200.00', 'due_month' => 12, 'provision_from' => '2027-01-01']), '2027-12', '1200.00');
    $html = $this->get(route('workspace.dashboard', $this->ws))->assertOk()->getContent();
    expect($html)->not->toContain('data-warning="plan_over_income"');
});

it('skipped and dropped payments leave the projection', function () {
    $rent = makeCategory($this->ws, 'Rent');
    $rule = makeFor($this->ws, RecurringRule::class, ['kind' => 'expense', 'category_id' => $rent->id, 'amount' => '800.00', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2027-12-01', 'ask_confirm' => true]);
    app(RecurringGenerator::class)->generate($rule);
    expect(($this->row)()->projectedClosing)->toBe('-800.00');
    app(DueService::class)->skip(PlanEntry::query()->whereDate('month', '2027-12-01')->sole());
    expect(($this->row)()->projectedClosing)->toBe('0.00')->and(($this->row)()->plannedExpenses)->toBe('800.00');
});

it('shows who put how much in a shared goal, quick add included', function () {
    $b = addMember($this->ws);
    $goal = makeGoal($this->ws, 'Trip');
    $s = app(GoalService::class);
    $s->movement($this->ws, $goal, $this->owner, GoalMovement::CONTRIBUTION, '300.00', '2027-12-01', null, $this->owner->id);
    Livewire::actingAs($b)->test(QuickAdd::class, ['workspace' => $this->ws])->call('setType', 'savings')
        ->set('goal', $goal->public_id)->set('member', $b->public_id)->set('occurred_on', '2027-12-02')->call('save', ['amount' => '120'])->assertHasNoErrors();
    expect($s->byMember($goal))->toBe([['name' => $this->owner->name, 'amount' => '300.00'], ['name' => $b->name, 'amount' => '120.00']]);
    $this->actingAs($this->owner)->get(route('workspace.goals.show', [$this->ws, $goal]))->assertOk()->assertSee('data-testid="goal-by-member"', false);
});
