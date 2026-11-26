<?php

use App\Modules\Debts\Models\Debt;
use App\Modules\Debts\Models\DebtPayment;
use App\Modules\Debts\Models\DebtSchedule;
use App\Modules\Debts\Services\DebtPlanner;
use App\Modules\Debts\Services\DebtScheduleService;
use App\Modules\Debts\Services\DebtService;
use App\Modules\Engine\VarianceBreakdown;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Insights\Services\PlannerInsights;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
    $this->owner = User::factory()->create();
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01']);
});

function planDebt($test, array $data = []): Debt
{
    $test->actingAs($test->owner)->post(route('workspace.debts.store', $test->ws), array_merge([
        'direction' => 'i_owe', 'person_name' => 'Maman', 'amount' => '1 000', 'started_on' => '2027-01-15', 'affects_balance' => '0',
    ], $data))->assertSessionHasNoErrors()->assertRedirect();

    return Debt::query()->withoutGlobalScopes()->latest('id')->first();
}

it('stores the type, the annual rate and the minimum payment', function () {
    $debt = planDebt($this, ['kind' => 'credit_card', 'interest_rate' => '19,99 %', 'minimum_payment' => '75']);
    expect($debt->kind)->toBe('credit_card')->and($debt->interest_rate)->toBe('19.9900')->and($debt->minimum_payment)->toBe('75.00');

    $this->actingAs($this->owner)->post(route('workspace.debts.store', $this->ws), [
        'direction' => 'i_owe', 'person_name' => 'X', 'amount' => '10', 'started_on' => '2027-03-01', 'interest_rate' => '150',
    ])->assertSessionHasErrors('interest_rate');

    $this->actingAs($this->owner)->get(route('workspace.debts.show', [$this->ws, $debt]))->assertOk()
        ->assertSee(__('debts.kinds.credit_card'))->assertSee('19.99 %')->assertSee(__('debts.estimate.source.minimum'));
});

it('plans "100 a month to Mum": in the plan and the projection, never as spending', function () {
    $debt = planDebt($this);
    $this->actingAs($this->owner)->post(route('workspace.debts.schedule.store', [$this->ws, $debt]), [
        'amount' => '100', 'frequency' => 'monthly', 'day' => '5', 'starts_on' => '2027-02-05',
    ])->assertSessionHasNoErrors();

    $f = app(DebtScheduleService::class)->forecast($this->ws, $debt->fresh());
    // February and March 5 are past and not done yet; the debt ends after 10 repayments.
    expect(collect($f['occurrences'])->pluck('status', 'date')->take(3)->all())->toBe(['2027-02-05' => 'due', '2027-03-05' => 'due', '2027-04-05' => 'planned'])
        ->and($f['occurrences'])->toHaveCount(10)
        ->and($f['end_date'])->toBe('2027-11-05')
        ->and($f['monthly'])->toBe('100.00');

    $r = engineFor($this->ws, '2027-03-10');
    expect($r->month('2027-02')->scheduledDebt)->toBe('-100.00')
        ->and($r->month('2027-02')->plannedClosing)->toBe('-100.00')
        ->and($r->month('2027-02')->actualExpenses)->toBe('0.00')
        ->and($r->month('2027-02')->actualClosing)->toBe('0.00')
        // The two repayments not made yet are expected this month by the projection.
        ->and($r->month('2027-03')->debtDue)->toBe('-200.00')
        ->and($r->month('2027-03')->projectedClosing)->toBe('-200.00')
        ->and($r->month('2027-04')->projectedClosing)->toBe('-300.00')
        ->and($r->month('2027-04')->plannedExpenses)->toBe('0.00')
        ->and($r->month('2027-12')->scheduledDebt)->toBe('0.00');

    // "Left to assign" counts it, the variance still adds up exactly.
    $apr = $r->month('2027-04');
    expect(PlannerInsights::leftToAssign($apr->plannedIncome, $apr->plannedExpenses, $apr->plannedSavings, 'CAD', $apr->plannedProvisions, $apr->provisionRelease, $apr->scheduledDebt))->toBe('-100.00');
    $v = VarianceBreakdown::compute(app(LedgerReader::class)->input($this->ws->fresh(), null, CarbonImmutable::parse('2027-03-10')), '2027-03');
    expect($v['debts'])->toBe('200.00')->and($v['check'])->toBe('0.00');

    $this->actingAs($this->owner)->get(route('workspace.planning', [$this->ws, 'month' => '2027-04']))->assertOk()->assertSee('data-testid="month-debt-planned"', false);
});

it('confirms a planned repayment: the plan does not count it twice', function () {
    $debt = planDebt($this);
    $schedule = app(DebtScheduleService::class)->save($this->ws, $debt, $this->owner, ['amount' => '100.00', 'frequency' => 'monthly', 'day' => 5, 'starts_on' => '2027-03-05', 'ends_on' => null]);

    $this->actingAs($this->owner)->post(route('workspace.debts.schedule.confirm', [$this->ws, $debt, $schedule]), [
        'scheduled_on' => '2027-03-05', 'amount' => '100.00', 'paid_on' => '2027-03-06',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('workspace.debts.schedule.confirm', [$this->ws, $debt, $schedule]), [
        'scheduled_on' => '2027-03-05', 'amount' => '100.00', 'paid_on' => '2027-03-06',
    ])->assertSessionHasErrors('scheduled_on');

    $mar = engineFor($this->ws, '2027-03-10')->month('2027-03');
    expect($mar->debtFlows)->toBe('-100.00')
        ->and($mar->plannedClosing)->toBe('-100.00')
        ->and($mar->actualClosing)->toBe('-100.00')
        ->and($mar->debtDue)->toBe('0.00')
        ->and($mar->projectedClosing)->toBe('-100.00')
        ->and(app(DebtService::class)->summary($debt->fresh(), $this->ws)['remaining'])->toBe('900.00');
});

it('splits interest from principal and estimates the end and the total interest', function () {
    $debt = planDebt($this, ['kind' => 'bank_loan', 'interest_rate' => '12', 'started_on' => '2027-03-01']);
    $schedule = app(DebtScheduleService::class)->save($this->ws, $debt, $this->owner, ['amount' => '100.00', 'frequency' => 'monthly', 'day' => 15, 'starts_on' => '2027-03-15', 'ends_on' => null]);

    $f = app(DebtScheduleService::class)->forecast($this->ws, $debt->fresh());
    expect($f['occurrences'])->toHaveCount(11)
        ->and($f['occurrences'][0])->toMatchArray(['amount' => '100.00', 'interest' => '10.00', 'principal' => '90.00'])
        ->and($f['occurrences'][10]['amount'])->toBe('58.98')
        ->and($f['remaining_interest'])->toBe('58.98')
        ->and($f['end_date'])->toBe('2028-01-15');

    $this->travelTo(CarbonImmutable::parse('2027-03-16 10:00:00'));
    app(DebtScheduleService::class)->confirm($this->ws, $debt->fresh(), $schedule, $this->owner, '2027-03-15', '100.00', '2027-03-15');
    $p = DebtPayment::query()->withoutGlobalScopes()->latest('id')->first();
    expect($p->interest)->toBe('10.00')
        ->and(app(DebtService::class)->summary($debt->fresh(), $this->ws)['remaining'])->toBe('910.00')
        ->and(app(DebtPlanner::class)->estimate($this->ws, $debt->fresh())['total_interest'])->toBe('58.98');

    // A repayment typed by hand: interest per day since the last one (31 days at 12 % on 910).
    app(DebtService::class)->addPayment($this->ws, $debt->fresh(), $this->owner, '200.00', '2027-04-15');
    expect(DebtPayment::query()->withoutGlobalScopes()->latest('id')->first()->interest)->toBe('9.27')
        ->and(app(DebtService::class)->summary($debt->fresh(), $this->ws)['remaining'])->toBe('719.27');
});

it('warns when the minimum does not cover the interest', function () {
    $debt = planDebt($this, ['interest_rate' => '24', 'minimum_payment' => '20']);
    $e = app(DebtPlanner::class)->estimate($this->ws, $debt);
    expect($e['never_ends'])->toBeTrue()->and($e['end_date'])->toBeNull();
    $this->actingAs($this->owner)->get(route('workspace.debts.show', [$this->ws, $debt]))->assertSee(__('debts.estimate.never'));
});

it('compares avalanche and snowball and gives the share of income', function () {
    $salary = makeIncomeSource($this->ws);
    planLine($this->ws, $salary, '2027-03', '4000.00');
    planDebt($this, ['person_name' => 'Visa', 'kind' => 'credit_card', 'amount' => '3000', 'interest_rate' => '19.99', 'minimum_payment' => '90']);
    planDebt($this, ['person_name' => 'Maman', 'amount' => '500', 'minimum_payment' => '50']);
    planDebt($this, ['person_name' => 'Maison', 'kind' => 'mortgage', 'amount' => '200000', 'interest_rate' => '5', 'minimum_payment' => '1100']);

    $o = app(DebtPlanner::class)->overview($this->ws, app(DebtService::class)->summaries($this->ws));
    expect($o['monthly'])->toBe('1240.00')->and($o['income'])->toBe('4000.00')
        ->and($o['ratio'])->toBe('31.00')->and($o['ratio_no_mortgage'])->toBe('3.50');

    $this->actingAs($this->owner)->get(route('workspace.debts', $this->ws))->assertOk()->assertSee('data-testid="debt-ratio"', false)->assertSee('31 %');

    $plan = app(DebtPlanner::class)->strategies($this->ws, '1500.00');
    expect($plan['strategies']['avalanche']['order'][0])->toBe(Debt::query()->withoutGlobalScopes()->where('person_name', 'Visa')->value('public_id'))
        ->and($plan['strategies']['snowball']['order'][0])->toBe(Debt::query()->withoutGlobalScopes()->where('person_name', 'Maman')->value('public_id'));

    $this->actingAs($this->owner)->get(route('workspace.debts.plan', [$this->ws, 'budget' => '1500']))->assertOk()
        ->assertSee(__('debts.plan.strategies.avalanche'))->assertSee(__('debts.plan.strategies.snowball'))->assertSee('data-testid="interest-avalanche"', false);
});

it('a schedule stops and only planners or the debt author change it', function () {
    $debt = planDebt($this);
    $schedule = app(DebtScheduleService::class)->save($this->ws, $debt, $this->owner, ['amount' => '100.00', 'frequency' => 'biweekly', 'day' => null, 'starts_on' => '2027-03-12', 'ends_on' => null]);
    expect(app(DebtScheduleService::class)->dates($schedule, '2027-03-01', '2027-04-30'))->toBe(['2027-03-12', '2027-03-26', '2027-04-09', '2027-04-23']);

    $this->actingAs($this->owner)->delete(route('workspace.debts.schedule.destroy', [$this->ws, $debt, $schedule]))->assertRedirect();
    expect(DebtSchedule::query()->withoutGlobalScopes()->first()->paused_at)->not->toBeNull()
        ->and(engineFor($this->ws, '2027-03-10')->month('2027-04')->scheduledDebt)->toBe('0.00');

    $stranger = User::factory()->create();
    $this->actingAs($stranger)->post(route('workspace.debts.schedule.store', [$this->ws, $debt]), ['amount' => '1', 'frequency' => 'monthly', 'starts_on' => '2027-03-12'])->assertNotFound();
});

it('a repayment typed by hand confirms the planned one: never counted twice', function () {
    $debt = planDebt($this);
    app(DebtScheduleService::class)->save($this->ws, $debt, $this->owner, ['amount' => '100.00', 'frequency' => 'monthly', 'day' => 5, 'starts_on' => '2027-03-05', 'ends_on' => null]);

    $this->actingAs($this->owner)->post(route('workspace.debts.payments.store', [$this->ws, $debt]), ['amount' => '100', 'paid_on' => '2027-03-06'])->assertSessionHasNoErrors();
    $p = DebtPayment::query()->withoutGlobalScopes()->latest('id')->first();
    expect($p->scheduled_on->toDateString())->toBe('2027-03-05')->and($p->debt_schedule_id)->not->toBeNull();

    $mar = engineFor($this->ws, '2027-03-10')->month('2027-03');
    expect($mar->plannedClosing)->toBe('-100.00')->and($mar->projectedClosing)->toBe('-100.00')->and($mar->debtDue)->toBe('0.00')
        ->and(app(DebtScheduleService::class)->forecast($this->ws, $debt->fresh())['end_date'])->toBe('2027-12-05');

    // "Extra" repayment: not an occurrence, it shortens the plan.
    $this->actingAs($this->owner)->post(route('workspace.debts.payments.store', [$this->ws, $debt]), ['amount' => '100', 'paid_on' => '2027-03-08', 'extra' => '1'])->assertSessionHasNoErrors();
    expect(DebtPayment::query()->withoutGlobalScopes()->latest('id')->first()->debt_schedule_id)->toBeNull()
        ->and(app(DebtScheduleService::class)->forecast($this->ws, $debt->fresh())['end_date'])->toBe('2027-11-05')
        ->and(engineFor($this->ws, '2027-03-10')->month('2027-03')->plannedClosing)->toBe('-200.00');
});

it('changing a running plan never rewrites the past months', function () {
    $debt = planDebt($this);
    app(DebtScheduleService::class)->save($this->ws, $debt, $this->owner, ['amount' => '100.00', 'frequency' => 'monthly', 'day' => 5, 'starts_on' => '2027-02-05', 'ends_on' => null]);
    $before = engineFor($this->ws, '2027-03-10');

    app(DebtScheduleService::class)->save($this->ws, $debt->fresh(), $this->owner, ['amount' => '150.00', 'frequency' => 'monthly', 'day' => 5, 'starts_on' => '2027-02-05', 'ends_on' => null]);
    $after = engineFor($this->ws, '2027-03-10');
    expect(DebtSchedule::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and($after->month('2027-02')->scheduledDebt)->toBe('-100.00')
        ->and($after->month('2027-02')->plannedClosing)->toBe($before->month('2027-02')->plannedClosing)
        ->and($after->month('2027-04')->scheduledDebt)->toBe('-150.00');

    // Stopping keeps the past too.
    $active = app(DebtScheduleService::class)->active($debt->fresh());
    app(DebtScheduleService::class)->stop($this->ws, $active);
    $stopped = engineFor($this->ws, '2027-03-10');
    expect($stopped->month('2027-02')->scheduledDebt)->toBe('-100.00')->and($stopped->month('2027-05')->scheduledDebt)->toBe('0.00');
});

it('money someone plans to give back is not counted before it arrives', function () {
    $debt = planDebt($this, ['direction' => 'owed_to_me', 'person_name' => 'Paul']);
    $s = app(DebtScheduleService::class)->save($this->ws, $debt, $this->owner, ['amount' => '50.00', 'frequency' => 'monthly', 'day' => 15, 'starts_on' => '2027-03-15', 'ends_on' => null]);
    $r = engineFor($this->ws, '2027-03-10');
    expect($r->month('2027-04')->scheduledDebt)->toBe('0.00')->and($r->month('2027-04')->projectedClosing)->toBe('0.00');

    $this->travelTo(CarbonImmutable::parse('2027-03-16 10:00:00'));
    app(DebtScheduleService::class)->confirm($this->ws, $debt, $s, $this->owner, '2027-03-15', '50.00', '2027-03-15');
    $mar = engineFor($this->ws, '2027-03-16')->month('2027-03');
    expect($mar->actualClosing)->toBe('50.00')->and($mar->plannedClosing)->toBe('50.00');
});

it('counts debt minimums as essential spending and extra repayments with savings', function () {
    app(CurrentWorkspace::class)->set($this->ws);
    $rent = makeCategory($this->ws, 'Loyer', ['is_essential' => true]);
    planLine($this->ws, $rent, '2027-03', '1000.00');
    planLine($this->ws, makeIncomeSource($this->ws), '2027-03', '4000.00');
    $debt = planDebt($this, ['kind' => 'car_loan', 'minimum_payment' => '300']);
    app(DebtScheduleService::class)->save($this->ws, $debt, $this->owner, ['amount' => '400.00', 'frequency' => 'monthly', 'day' => 20, 'starts_on' => '2027-03-20', 'ends_on' => null]);

    $insights = app(PlannerInsights::class);
    $r = engineFor($this->ws, '2027-03-10');
    expect($insights->essentialMonthly($r, '2027-03'))->toBe('1300.00');

    $nws = $insights->needsWantsSavings($r, '2027-03', '2027-03', 'CAD');
    // Needs: rent 1000 + minimum 300 = 32.5 %; the 100 repaid above the minimum goes with savings: 2.5 %.
    expect($nws['needs']['planned'])->toBe('32.50')->and($nws['savings']['planned'])->toBe('2.50');
});

it('flags a minimum payment that is not planned yet, and guides credit cards', function () {
    $debt = planDebt($this, ['kind' => 'credit_card', 'interest_rate' => '19.99', 'minimum_payment' => '85']);
    $this->actingAs($this->owner)->get(route('workspace.debts.show', [$this->ws, $debt]))
        ->assertSee('data-testid="minimum-unplanned"', false)->assertSee('data-testid="credit-card-hint"', false);
    app(DebtScheduleService::class)->save($this->ws, $debt, $this->owner, ['amount' => '85.00', 'frequency' => 'monthly', 'day' => 20, 'starts_on' => '2027-03-20', 'ends_on' => null]);
    $this->actingAs($this->owner)->get(route('workspace.debts.show', [$this->ws, $debt]))->assertDontSee('data-testid="minimum-unplanned"', false);
});
