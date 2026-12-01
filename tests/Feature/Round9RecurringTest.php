<?php

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\AutoPayService;
use App\Modules\Ledger\Services\DueService;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00')); // a Wednesday, ISO week 10
    $this->owner = User::factory()->create(['locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01']);
    app(CurrentWorkspace::class)->set($this->ws);
    $this->actingAs($this->owner);
    $this->rent = makeCategory($this->ws, 'My rent');
    $this->fixed = fn (string $mode, int $day = 5, $line = null) => $this->post(route('workspace.planning.fixed', $this->ws), ['target' => ($line ?? $this->rent)->public_id, 'mode' => $mode, 'day' => $day, 'month' => '2027-03']);
    $this->due = fn () => app(DueService::class)->list($this->ws);
    $this->pay = function (string $frequency = 'biweekly', string $date = '2027-03-03') {
        $this->post(route('workspace.income.store', $this->ws), ['name' => 'Pay', 'frequency' => $frequency, 'amount' => '1500', 'anchor_date' => $date])->assertSessionHasNoErrors();

        return IncomeSource::query()->firstOrFail();
    };
    $this->dates = fn (string $month) => PlanEntry::query()->where('kind', 'income')->whereDate('month', $month.'-01')->orderBy('expected_date')->get()->map(fn ($e) => $e->expected_date->toDateString())->all();
});

// ---- Pay every two weeks ----------------------------------------------------

it('follows my own pay day and my own weeks', function () {
    ($this->pay)();
    expect(($this->dates)('2027-03'))->toBe(['2027-03-03', '2027-03-17', '2027-03-31'])
        ->and(($this->dates)('2027-04'))->toBe(['2027-04-14', '2027-04-28']);
    $this->get(route('workspace.income', $this->ws))->assertOk()->assertSee('data-testid="next-pays"', false)->assertSee('Wed 17 Mar');
});

it('moves the pay to another weekday and other weeks, keeping what was received', function () {
    $source = ($this->pay)();
    $first = PlanEntry::query()->where('kind', 'income')->orderBy('expected_date')->first();
    app(TransactionService::class)->receiveIncome($this->ws, $this->owner, $first);

    $this->put(route('workspace.income.schedule', [$this->ws, $source]), ['next_date' => '2027-03-11', 'frequency' => 'biweekly', 'amount' => '1600'])->assertSessionHasNoErrors();
    expect(($this->dates)('2027-03'))->toBe(['2027-03-03', '2027-03-11', '2027-03-25'])
        ->and(($this->dates)('2027-04'))->toBe(['2027-04-08', '2027-04-22'])
        ->and(Transaction::query()->where('type', 'income')->count())->toBe(1)
        ->and(engineFor($this->ws, '2027-03-10')->month('2027-04')->plannedIncome)->toBe('3200.00');

    // The nightly job never brings the old dates back.
    app(RecurringGenerator::class)->extendAll();
    expect(($this->dates)('2027-03'))->toBe(['2027-03-03', '2027-03-11', '2027-03-25']);
});

it('replaces a pay calendar nothing was received on, with no ghost dates', function () {
    $source = ($this->pay)('biweekly', '2027-03-12');
    $this->put(route('workspace.income.schedule', [$this->ws, $source]), ['next_date' => '2027-03-18', 'frequency' => 'weekly', 'amount' => '700'])->assertSessionHasNoErrors();
    expect(RecurringRule::query()->count())->toBe(1)
        ->and(($this->dates)('2027-03'))->toBe(['2027-03-18', '2027-03-25'])
        ->and($source->fresh()->frequency)->toBe('weekly');
});

it('refuses a pay date in the past and other people\'s incomes', function () {
    $source = ($this->pay)();
    $this->put(route('workspace.income.schedule', [$this->ws, $source]), ['next_date' => '2027-03-01', 'frequency' => 'weekly', 'amount' => '1'])
        ->assertSessionHasErrorsIn('schedule_'.$source->public_id, 'next_date');
    $this->actingAs(User::factory()->create())->put(route('workspace.income.schedule', [$this->ws, $source]), ['next_date' => '2027-04-01', 'frequency' => 'weekly', 'amount' => '1'])->assertNotFound();
});

// ---- Fixed expenses ---------------------------------------------------------

it('asks for one tap on the date of a fixed expense, and records it once', function () {
    planLine($this->ws, $this->rent, '2027-03', '1200.00');
    ($this->fixed)('ask')->assertSessionHasNoErrors();
    expect(engineFor($this->ws, '2027-03-10')->month('2027-03')->plannedExpenses)->toBe('1200.00')
        ->and(($this->due)())->toHaveCount(1);
    $entry = ($this->due)()->first();
    $this->get(route('workspace.dashboard', $this->ws))->assertOk()->assertSee('data-testid="due-entry"', false);

    $this->post(route('workspace.due.confirm', [$this->ws, $entry]))->assertSessionHas('undo_url');
    $this->post(route('workspace.due.confirm', [$this->ws, $entry]));
    $tx = Transaction::query()->get();
    expect($tx)->toHaveCount(1)->and((string) $tx[0]->amount)->toBe('1200.00')->and($tx[0]->occurred_on->toDateString())->toBe('2027-03-05')
        ->and(($this->due)())->toHaveCount(0)
        ->and(engineFor($this->ws, '2027-03-10')->month('2027-03')->actualExpenses)->toBe('1200.00');

    $this->post(route('workspace.due.undo', [$this->ws, $entry, 'tx' => $tx[0]->public_id]))->assertSessionHasNoErrors();
    expect(Transaction::query()->count())->toBe(0)->and(($this->due)())->toHaveCount(1);
});

it('accepts another amount, can be skipped, and confirms everything at once', function () {
    $lines = collect(['Car', 'Phone', 'Internet'])->map(function ($name) {
        $c = makeCategory($this->ws, $name);
        planLine($this->ws, $c, '2027-03', '100.00');
        ($this->fixed)('ask', 3, $c);

        return $c;
    });
    $due = ($this->due)();
    expect($due)->toHaveCount(3);
    $this->post(route('workspace.due.confirm', [$this->ws, $due[0]]), ['amount' => '98,50'])->assertSessionHasNoErrors();
    $this->post(route('workspace.due.skip', [$this->ws, $due[1]]));
    $this->post(route('workspace.due.confirm-all', $this->ws));
    expect(Transaction::query()->pluck('amount')->map(fn ($a) => (string) $a)->sort()->values()->all())->toBe(['98.50', '100.00'])
        ->and(($this->due)())->toHaveCount(0);
});

it('does not ask for what was already typed by hand', function () {
    planLine($this->ws, $this->rent, '2027-03', '1200.00');
    spend($this->ws, $this->rent, '1200.00', '2027-03-02');
    ($this->fixed)('ask');
    expect(($this->due)())->toHaveCount(0);
    ($this->fixed)('auto');
    expect(app(AutoPayService::class)->run(CarbonImmutable::today()))->toBe(0)->and(Transaction::query()->count())->toBe(1);
});

it('records a fixed expense by itself on its day, never twice even after an edit', function () {
    planLine($this->ws, $this->rent, '2027-03', '1200.00');
    ($this->fixed)('auto', 8)->assertSessionHasNoErrors();
    expect(app(AutoPayService::class)->run(CarbonImmutable::today()))->toBe(1);
    $rule = RecurringRule::query()->firstOrFail();
    $this->put(route('workspace.recurring.update', [$this->ws, $rule]), ['amount' => '1250', 'frequency' => 'monthly', 'mode' => 'auto'])->assertSessionHasNoErrors();
    expect(app(AutoPayService::class)->run(CarbonImmutable::today()))->toBe(0)->and(Transaction::query()->count())->toBe(1);
    expect(app(AutoPayService::class)->run(CarbonImmutable::parse('2027-04-08')))->toBe(1);
});

it('changes the day without changing the amounts', function () {
    planLine($this->ws, $this->rent, '2027-03', '1200.00');
    ($this->fixed)('ask', 5);
    ($this->fixed)('ask', 31);
    expect(PlanEntry::query()->whereDate('month', '2027-04-01')->first()->expected_date->toDateString())->toBe('2027-04-30')
        ->and(engineFor($this->ws, '2027-03-10')->month('2027-04')->plannedExpenses)->toBe('1200.00')
        ->and(($this->due)())->toHaveCount(0)
        ->and(RecurringRule::query()->count())->toBe(1);
    ($this->fixed)('manual', 31);
    expect(RecurringRule::query()->first()->ask_confirm)->toBeFalse();
});

it('needs a planned amount first', function () {
    ($this->fixed)('ask')->assertSessionHasErrors('mode');
});

it('adds a fixed expense in one step from Planning', function () {
    $this->post(route('workspace.planning.lines.store', $this->ws), ['type' => 'expense', 'name' => 'Car loan', 'amount' => '450', 'scope' => 'recurring', 'month' => '2027-03', 'mode' => 'ask', 'day' => 9])->assertSessionHasNoErrors();
    expect(($this->due)())->toHaveCount(1)->and(($this->due)()->first()->expected_date->toDateString())->toBe('2027-03-09');
});

it('never asks for variable lines', function () {
    $food = makeCategory($this->ws, 'Food');
    makeFor($this->ws, RecurringRule::class, ['kind' => 'expense', 'category_id' => $food->id, 'amount' => '800.00', 'frequency' => 'monthly', 'interval' => 1, 'anchor_date' => '2027-03-01']);
    app(RecurringGenerator::class)->extendAll();
    expect(($this->due)())->toHaveCount(0);
});

it('keeps an unpaid fixed expense owed, in the projection, until it is paid late', function () {
    $p = fn (string $today = '2027-03-10') => engineFor($this->ws, $today)->month(substr($today, 0, 7))->projectedClosing;
    planLine($this->ws, $this->rent, '2027-03', '1200.00');
    ($this->fixed)('ask');
    $entry = ($this->due)()->first();
    $this->post(route('workspace.due.unpaid', [$this->ws, $entry]))->assertSessionHasNoErrors();
    expect(($this->due)())->toHaveCount(0)->and(app(DueService::class)->unpaid($this->ws))->toHaveCount(1)
        ->and(Transaction::query()->count())->toBe(0)->and($p())->toBe('-1200.00');
    $this->get(route('workspace.dashboard', $this->ws))->assertOk()->assertSee('data-testid="unpaid-entry"', false);

    // Next month: the old rent and the new one are both expected.
    $this->travelTo(CarbonImmutable::parse('2027-04-03 09:00'));
    expect($p('2027-04-03'))->toBe('-2400.00');
    $this->post(route('workspace.due.settle', [$this->ws, $entry]), ['occurred_on' => '2027-04-03'])->assertSessionHasNoErrors();
    $this->post(route('workspace.due.settle', [$this->ws, $entry]), ['occurred_on' => '2027-04-03']);
    expect(Transaction::query()->count())->toBe(1)->and($p('2027-04-03'))->toBe('-2400.00')
        ->and(app(DueService::class)->unpaid($this->ws))->toHaveCount(0);

    // The late payment is deleted: owed again.
    $this->delete(route('workspace.transactions.destroy', [$this->ws, Transaction::query()->first()]));
    expect(app(DueService::class)->unpaid($this->ws))->toHaveCount(1)->and($p('2027-04-03'))->toBe('-2400.00');
    $this->post(route('workspace.due.drop', [$this->ws, $entry]))->assertSessionHasNoErrors();
    expect($p('2027-04-03'))->toBe('-1200.00')->and(app(DueService::class)->unpaid($this->ws))->toHaveCount(0);
});

it('takes back an automatic payment that did not happen, and never records it again', function () {
    planLine($this->ws, $this->rent, '2027-03', '1200.00');
    ($this->fixed)('auto', 8);
    app(AutoPayService::class)->run(CarbonImmutable::today());
    $tx = Transaction::query()->sole();
    $this->get(route('workspace.transactions', $this->ws))->assertOk()->assertSee(route('workspace.transactions.unpaid', [$this->ws, $tx]));
    $this->post(route('workspace.transactions.unpaid', [$this->ws, $tx]))->assertSessionHasNoErrors();
    expect(Transaction::query()->count())->toBe(0)->and(app(DueService::class)->unpaid($this->ws))->toHaveCount(1)
        ->and(app(AutoPayService::class)->run(CarbonImmutable::today()))->toBe(0);
    $this->actingAs(User::factory()->create())->post(route('workspace.due.settle', [$this->ws, app(DueService::class)->unpaid($this->ws)->first()]), ['occurred_on' => '2027-03-10'])->assertNotFound();
});

it('protects the confirmations', function () {
    planLine($this->ws, $this->rent, '2027-03', '1200.00');
    ($this->fixed)('ask');
    $entry = ($this->due)()->first();
    $other = User::factory()->create();
    $otherWs = workspaceFor($other);
    $this->actingAs($other)->post(route('workspace.due.confirm', [$this->ws, $entry]))->assertNotFound();
    $this->post(route('workspace.due.confirm', [$otherWs, $entry]))->assertNotFound();
    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(0);
});
