<?php

use App\Modules\Debts\Models\Debt;
use App\Modules\Debts\Models\DebtPayment;
use App\Modules\Debts\Services\DebtService;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\MonthClosure;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
    $this->owner = User::factory()->create();
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01']);
});

function newDebt($test, array $data = []): Debt
{
    $test->actingAs($test->owner)->post(route('workspace.debts.store', $test->ws), array_merge([
        'direction' => 'i_owe', 'person_name' => 'Marie', 'amount' => '1 000,00', 'started_on' => '2027-02-01',
        'due_date' => '2027-06-30', 'affects_balance' => '1',
    ], $data))->assertSessionHasNoErrors()->assertRedirect();

    return Debt::query()->withoutGlobalScopes()->latest('id')->first();
}

it('records money I owe and partial repayments down to zero', function () {
    $debt = newDebt($this);
    expect($debt->amount)->toBe('1000.00')->and($debt->status)->toBe('open');

    $this->actingAs($this->owner)->post(route('workspace.debts.payments.store', [$this->ws, $debt]), ['amount' => '300', 'paid_on' => '2027-03-01'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->owner)->get(route('workspace.debts.show', [$this->ws, $debt]))->assertOk()->assertSee('Marie')->assertSee(__('debts.add_payment.i_owe'));

    $s = app(DebtService::class)->summary($debt->fresh(), $this->ws);
    expect($s['paid'])->toBe('300.00')->and($s['remaining'])->toBe('700.00')->and($s['progress_pct'])->toBe('30.00')->and($s['state'])->toBe('open');

    // More than what is left is refused, to the cent.
    $this->actingAs($this->owner)->post(route('workspace.debts.payments.store', [$this->ws, $debt]), ['amount' => '700.01', 'paid_on' => '2027-03-02'])
        ->assertSessionHasErrors('amount');
    $this->actingAs($this->owner)->post(route('workspace.debts.payments.store', [$this->ws, $debt]), ['amount' => '700', 'paid_on' => '2027-03-02'])
        ->assertSessionHasNoErrors();

    expect($debt->fresh()->status)->toBe('settled')->and($debt->fresh()->settled_at)->not->toBeNull();

    // Deleting a repayment reopens the debt.
    $payment = DebtPayment::query()->withoutGlobalScopes()->latest('id')->first();
    $this->actingAs($this->owner)->delete(route('workspace.debts.payments.destroy', [$this->ws, $debt, $payment]))->assertRedirect();
    expect($debt->fresh()->status)->toBe('open');
});

it('moves the balance without counting income or spending', function () {
    // Borrowed 1000 in February (+1000), repaid 300 in March (−300).
    $borrowed = newDebt($this);
    // Lent 200 in March (−200), 50 given back (+50).
    $lent = newDebt($this, ['direction' => 'owed_to_me', 'person_name' => 'Paul', 'amount' => '200', 'started_on' => '2027-03-02', 'due_date' => '']);
    app(DebtService::class)->addPayment($this->ws, $borrowed, $this->owner, '300.00', '2027-03-03');
    app(DebtService::class)->addPayment($this->ws, $lent, $this->owner, '50.00', '2027-03-04');

    $r = engineFor($this->ws, '2027-03-10');
    $feb = $r->month('2027-02');
    $mar = $r->month('2027-03');
    expect($feb->debtFlows)->toBe('1000.00')
        ->and($feb->actualIncome)->toBe('0.00')
        ->and($feb->actualClosing)->toBe('1000.00')
        ->and($mar->debtFlows)->toBe('-450.00')
        ->and($mar->actualExpenses)->toBe('0.00')
        ->and($mar->actualIncome)->toBe('0.00')
        ->and($mar->actualClosing)->toBe('550.00')
        ->and($mar->projectedClosing)->toBe('550.00');
});

it('an earlier debt only counts its repayments', function () {
    $debt = newDebt($this, ['affects_balance' => '0', 'started_on' => '2026-06-01']);
    app(DebtService::class)->addPayment($this->ws, $debt, $this->owner, '100.00', '2027-03-05');

    $mar = engineFor($this->ws, '2027-03-10')->month('2027-03');
    expect($mar->debtFlows)->toBe('-100.00')->and($mar->actualClosing)->toBe('-100.00');
});

it('refuses dates the balance cannot hold', function () {
    // Money through the account before the budget starts.
    $this->actingAs($this->owner)->post(route('workspace.debts.store', $this->ws), [
        'direction' => 'i_owe', 'person_name' => 'Marie', 'amount' => '100', 'started_on' => '2026-12-01', 'affects_balance' => '1',
    ])->assertSessionHasErrors('started_on');
    // A loan in the future.
    $this->actingAs($this->owner)->post(route('workspace.debts.store', $this->ws), [
        'direction' => 'i_owe', 'person_name' => 'Marie', 'amount' => '100', 'started_on' => '2027-04-01', 'affects_balance' => '1',
    ])->assertSessionHasErrors('started_on');
    // Due date before the loan.
    $this->actingAs($this->owner)->post(route('workspace.debts.store', $this->ws), [
        'direction' => 'i_owe', 'person_name' => 'Marie', 'amount' => '100', 'started_on' => '2027-03-01', 'due_date' => '2027-02-01', 'affects_balance' => '1',
    ])->assertSessionHasErrors('due_date');
    // Zero amount.
    $this->actingAs($this->owner)->post(route('workspace.debts.store', $this->ws), [
        'direction' => 'i_owe', 'person_name' => 'Marie', 'amount' => '0', 'started_on' => '2027-03-01', 'affects_balance' => '1',
    ])->assertSessionHasErrors('amount');

    $debt = newDebt($this);
    // Repayment before the loan, or in the future.
    $this->actingAs($this->owner)->post(route('workspace.debts.payments.store', [$this->ws, $debt]), ['amount' => '10', 'paid_on' => '2027-01-15'])
        ->assertSessionHasErrors('paid_on');
    $this->actingAs($this->owner)->post(route('workspace.debts.payments.store', [$this->ws, $debt]), ['amount' => '10', 'paid_on' => '2027-03-11'])
        ->assertSessionHasErrors('paid_on');
});

it('flags overdue debts and totals each direction', function () {
    newDebt($this, ['due_date' => '2027-03-01']);                                                           // overdue, I owe 1000
    newDebt($this, ['direction' => 'owed_to_me', 'person_name' => 'Paul', 'amount' => '250', 'due_date' => '2027-04-01']);

    $t = app(DebtService::class)->totals($this->ws);
    expect($t['i_owe'])->toBe('1000.00')->and($t['owed_to_me'])->toBe('250.00')->and($t['net'])->toBe('-750.00')
        ->and($t['overdue_i_owe'])->toBe(1)->and($t['overdue_owed_to_me'])->toBe(0);

    $this->actingAs($this->owner)->get(route('workspace.debts', $this->ws))->assertOk()
        ->assertSee('Marie')->assertSee('Paul')->assertSee(__('debts.states.overdue'));
    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertOk()->assertSee(__('debts.dashboard_title'));
});

it('cancels (forgives) the rest and reopens', function () {
    $debt = newDebt($this);
    $this->actingAs($this->owner)->post(route('workspace.debts.status', [$this->ws, $debt]), ['status' => 'cancelled'])->assertRedirect();
    expect($debt->fresh()->status)->toBe('cancelled');
    expect(app(DebtService::class)->totals($this->ws)['i_owe'])->toBe('0.00');

    $this->actingAs($this->owner)->post(route('workspace.debts.payments.store', [$this->ws, $debt]), ['amount' => '10', 'paid_on' => '2027-03-05'])
        ->assertSessionHasErrors('amount');

    $this->actingAs($this->owner)->post(route('workspace.debts.status', [$this->ws, $debt]), ['status' => 'open']);
    expect($debt->fresh()->status)->toBe('open');
});

it('edits a debt but never below what is already repaid', function () {
    $debt = newDebt($this);
    app(DebtService::class)->addPayment($this->ws, $debt, $this->owner, '400.00', '2027-03-01');

    $this->actingAs($this->owner)->put(route('workspace.debts.update', [$this->ws, $debt]), [
        'person_name' => 'Marie D.', 'amount' => '300', 'started_on' => '2027-02-01', 'affects_balance' => '1',
    ])->assertSessionHasErrors('amount');
    $this->actingAs($this->owner)->put(route('workspace.debts.update', [$this->ws, $debt]), [
        'person_name' => 'Marie D.', 'amount' => '400', 'started_on' => '2027-02-01', 'affects_balance' => '1',
    ])->assertSessionHasNoErrors();

    expect($debt->fresh()->person_name)->toBe('Marie D.')->and($debt->fresh()->status)->toBe('settled');
});

it('keeps debts inside their workspace', function () {
    $debt = newDebt($this);
    $other = User::factory()->create();
    $otherWs = workspaceFor($other);

    $this->actingAs($other)->get(route('workspace.debts.show', [$this->ws, $debt]))->assertNotFound();
    $this->actingAs($other)->get(route('workspace.debts.show', [$otherWs, $debt]))->assertNotFound();
    $this->actingAs($other)->post(route('workspace.debts.payments.store', [$otherWs, $debt]), ['amount' => '10', 'paid_on' => '2027-03-05'])->assertNotFound();
});

it('can be switched off by the platform admin', function () {
    settings()->set('features.debts', false);
    $this->actingAs($this->owner)->get(route('workspace.debts', $this->ws))->assertNotFound();
});

it('expects what I still owe in the projection of the due month, never in planned or actual', function () {
    // Borrowed 1000 in February, due in May; 300 already repaid.
    $debt = newDebt($this, ['due_date' => '2027-05-15']);
    app(DebtService::class)->addPayment($this->ws, $debt, $this->owner, '300.00', '2027-03-01');
    // Money owed to me is not counted in advance.
    newDebt($this, ['direction' => 'owed_to_me', 'person_name' => 'Paul', 'amount' => '200', 'started_on' => '2027-03-02', 'due_date' => '2027-05-01']);

    $r = engineFor($this->ws, '2027-03-10', '2027-06');
    $may = $r->month('2027-05');
    expect($may->debtDue)->toBe('-700.00')
        ->and($may->plannedResult)->toBe('0.00')
        ->and($may->projectedClosing)->toBe('-200.00')   // 1000 − 300 − 200 (lent) − 700 still due
        ->and($r->month('2027-06')->projectedClosing)->toBe('-200.00')
        ->and($r->month('2027-04')->projectedClosing)->toBe('500.00');

    // Overdue: expected in the current month.
    $this->travelTo(CarbonImmutable::parse('2027-06-10 10:00:00'));
    expect(engineFor($this->ws, '2027-06-10', '2027-07')->month('2027-06')->debtDue)->toBe('-700.00');
});

it('dates the settlement on the last repayment and shows what was forgiven', function () {
    $debt = newDebt($this);
    app(DebtService::class)->addPayment($this->ws, $debt, $this->owner, '1000.00', '2027-02-20');
    expect($debt->fresh()->settled_at->toDateString())->toBe('2027-02-20');

    $other = newDebt($this, ['person_name' => 'Luc', 'amount' => '500']);
    app(DebtService::class)->addPayment($this->ws, $other, $this->owner, '100.00', '2027-03-01');
    app(DebtService::class)->setStatus($this->ws, $other, 'cancelled');
    $s = app(DebtService::class)->summary($other->fresh(), $this->ws);
    expect($s['cancelled'])->toBe('400.00')->and($s['state'])->toBe('cancelled');
    $this->actingAs($this->owner)->get(route('workspace.debts.show', [$this->ws, $other]))->assertOk()->assertSee(__('debts.cancelled_amount'));
});

it('marks a closed month for review when a debt changes it', function () {
    $debt = newDebt($this);
    $closure = makeFor($this->ws, MonthClosure::class, ['month' => '2027-02-01', 'closed_at' => now()]);

    app(DebtService::class)->delete($this->ws, $debt);
    expect((bool) $closure->fresh()->needs_review)->toBeTrue();
});

it('changes the direction only while nothing is repaid', function () {
    $debt = newDebt($this);
    $payload = ['person_name' => 'Marie', 'amount' => '1000', 'started_on' => '2027-02-01', 'affects_balance' => '1', 'direction' => 'owed_to_me'];
    $this->actingAs($this->owner)->put(route('workspace.debts.update', [$this->ws, $debt]), $payload)->assertSessionHasNoErrors();
    expect($debt->fresh()->direction)->toBe('owed_to_me');

    app(DebtService::class)->addPayment($this->ws, $debt->fresh(), $this->owner, '10.00', '2027-03-01');
    $this->actingAs($this->owner)->put(route('workspace.debts.update', [$this->ws, $debt]), ['direction' => 'i_owe'] + $payload)->assertSessionHasErrors('direction');
});

it('shows debts apart in reports, planning and exports', function () {
    newDebt($this, ['started_on' => '2027-03-01', 'due_date' => '2027-03-31']);

    $this->actingAs($this->owner)->get(route('workspace.reports', $this->ws))->assertOk()->assertSee(__('finance.debts'));
    $this->actingAs($this->owner)->get(route('workspace.planning', $this->ws).'?month=2027-03')->assertOk()->assertSee(__('finance.debt_due'));
});
