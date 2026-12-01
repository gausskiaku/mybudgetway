<?php

use App\Modules\Circles\Models\Circle;
use App\Modules\Circles\Models\CircleMovement;
use App\Modules\Circles\Services\CircleService;
use App\Modules\Engine\VarianceBreakdown;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Wealth\Services\WealthService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-20'));
    $this->owner = User::factory()->create(['locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01', 'opening_balance' => '10000.00']);
    app(CurrentWorkspace::class)->set($this->ws);
    $this->actingAs($this->owner);
    $this->create = fn (array $extra = []) => $this->post(route('workspace.circles.store', $this->ws), array_merge([
        'name' => 'Friends', 'contribution' => '2000', 'frequency' => 'biweekly', 'start_date' => '2027-01-06', 'rounds' => 10, 'my_round' => 3, 'pays_own_round' => 1,
    ], $extra));
    $this->row = fn (string $ym, string $today = '2027-01-20') => engineFor($this->ws, $today, '2027-12')->month($ym);
    $this->confirm = fn (int $round, string $type = 'contribution', array $data = []) => $this->post(route('workspace.circles.confirm', [$this->ws, Circle::first(), $round, $type]), $data);
});

it('plans 10 turns every 2 weeks and the pot at my turn', function () {
    ($this->create)()->assertSessionHasNoErrors();
    $c = Circle::first();
    expect((string) $c->payout)->toBe('20000.00')
        ->and($c->dateOf(3)->toDateString())->toBe('2027-02-03')
        ->and($c->dateOf(10)->toDateString())->toBe('2027-05-12')
        // January: 6 and 20; February: 3 (paid and pot) and 17.
        ->and(($this->row)('2027-01')->circlePlanned)->toBe('-4000.00')
        ->and(($this->row)('2027-02')->circlePlanned)->toBe('16000.00')
        // Over the whole circle: 10 × 2,000 paid, 20,000 received.
        ->and(($this->row)('2027-05')->plannedClosing)->toBe('10000.00')
        ->and(($this->row)('2027-05')->projectedClosing)->toBe('10000.00')
        ->and(($this->row)('2027-01')->plannedIncome)->toBe('0.00')
        ->and(($this->row)('2027-01')->plannedExpenses)->toBe('0.00');
});

it('confirms a turn in one tap, once, with undo', function () {
    ($this->create)();
    expect(($this->row)('2027-01')->actualClosing)->toBe('10000.00');
    ($this->confirm)(1)->assertSessionHas('undo_url');
    ($this->confirm)(1);
    expect(CircleMovement::count())->toBe(1)
        ->and(($this->row)('2027-01')->actualClosing)->toBe('8000.00')
        ->and(($this->row)('2027-01')->projectedClosing)->toBe('6000.00'); // the 20th still expected
    $this->delete(route('workspace.circles.undo', [$this->ws, Circle::first(), CircleMovement::first()]));
    expect(($this->row)('2027-01')->actualClosing)->toBe('10000.00');
    ($this->confirm)(99)->assertNotFound();
});

it('does not expect twice a turn confirmed early, nor forget a late one', function () {
    ($this->create)();
    ($this->confirm)(1);
    ($this->confirm)(2);
    ($this->confirm)(3, 'payout', ['occurred_on' => '2027-01-19']); // received two weeks early
    expect(($this->row)('2027-01')->actualClosing)->toBe('26000.00')
        ->and(($this->row)('2027-05')->projectedClosing)->toBe('10000.00');

    // A month later nothing more was confirmed: the late turns are still expected, in the current month.
    $feb = ($this->row)('2027-02', '2027-02-25');
    expect($feb->actualClosing)->toBe('26000.00')->and($feb->projectedClosing)->toBe('22000.00')
        ->and(($this->row)('2027-05', '2027-02-25')->projectedClosing)->toBe('10000.00');
});

it('is an asset before my turn and a debt after it', function () {
    ($this->create)();
    $service = app(CircleService::class);
    ($this->confirm)(1);
    ($this->confirm)(2);
    expect($service->summary(Circle::first(), $this->ws)['position'])->toBe('4000.00')
        ->and($service->netWorthAt($this->ws, '2027-01'))->toBe(['assets' => '4000.00', 'liabilities' => '0.00']);
    ($this->confirm)(3, 'contribution');
    ($this->confirm)(3, 'payout');
    expect($service->summary(Circle::first(), $this->ws)['position'])->toBe('-14000.00')
        ->and($service->netWorthAt($this->ws, '2027-01'))->toBe(['assets' => '0.00', 'liabilities' => '14000.00'])
        ->and(app(WealthService::class)->history($this->ws, '2027-01', '2027-01')['2027-01']['net'])->toBe('-14000.00');
});

it('keeps the explanation of the gap exact', function () {
    ($this->create)();
    ($this->confirm)(1);
    $v = VarianceBreakdown::compute(app(LedgerReader::class)->input($this->ws, '2027-12', CarbonImmutable::parse('2027-01-20')), '2027-01');
    expect($v['circles'])->toBe('2000.00')->and($v['check'])->toBe('0.00');
});

it('takes over a circle already started without moving the balance', function () {
    ($this->create)(['start_date' => '2026-12-09', 'rounds_done' => 3, 'my_round' => 2]);
    $s = app(CircleService::class)->summary(Circle::first(), $this->ws);
    expect($s['paid'])->toBe('6000.00')->and($s['received'])->toBe('20000.00')->and($s['position'])->toBe('-14000.00')->and($s['to_pay'])->toBe('14000.00')
        ->and(($this->row)('2027-01')->actualClosing)->toBe('10000.00')
        ->and(($this->row)('2027-12')->projectedClosing)->toBe('-4000.00');
});

it('owes the payments left after the pot, whatever was received', function () {
    ($this->create)();
    foreach ([1, 2, 3] as $r) {
        ($this->confirm)($r);
    }
    ($this->confirm)(3, 'payout', ['amount' => '19500', 'occurred_on' => '2027-01-20'])->assertSessionHasNoErrors();
    expect(app(CircleService::class)->summary(Circle::first(), $this->ws)['position'])->toBe('-14000.00')
        ->and(app(CircleService::class)->netWorthAt($this->ws, '2027-01'))->toBe(['assets' => '0.00', 'liabilities' => '14000.00']);
    foreach (range(4, 10) as $r) {
        ($this->confirm)($r);
    }
    expect(app(CircleService::class)->netWorthAt($this->ws, '2027-12'))->toBe(['assets' => '0.00', 'liabilities' => '0.00']);
});

it('keeps the payments left out of what can be assigned', function () {
    ($this->create)();
    // February: 20,000 received, 4,000 paid, 12,000 still to pay from March on: 4,000 free.
    $left = fn (string $ym) => bcadd(($this->row)($ym)->circlePlanned, ($this->row)($ym)->circleReserve, 2);
    expect($left('2027-01'))->toBe('-4000.00')->and($left('2027-02'))->toBe('4000.00')
        ->and($left('2027-03'))->toBe('0.00')->and($left('2027-05'))->toBe('0.00');
    $s = app(CircleService::class)->summary(Circle::first(), $this->ws);
    expect($s['reserve'])->toBe('14000.00')->and($s['free'])->toBe('6000.00');
    $this->get(route('workspace.circles.show', [$this->ws, Circle::first()]))->assertSee('14,000.00')->assertSee('6,000.00');
});

it('records a loss when the group stops paying', function () {
    ($this->create)();
    ($this->confirm)(1);
    $this->post(route('workspace.circles.status', [$this->ws, Circle::first()]), ['status' => 'lost'])->assertSessionHasNoErrors();
    expect(app(CircleService::class)->netWorthAt($this->ws, '2027-01')['assets'])->toBe('0.00')
        ->and(($this->row)('2027-12')->projectedClosing)->toBe('8000.00');
});

it('warns when a line already plans the circle, and refuses impossible takeovers', function () {
    makeCategory($this->ws, 'Ristourne amis');
    $this->get(route('workspace.circles', $this->ws))->assertSee('data-testid="circle-double"', false);
    ($this->create)(['rounds_done' => 5])->assertSessionHasErrors('rounds_done');
    ($this->create)(['start_date' => '2026-12-09', 'rounds_done' => 2])->assertSessionHasNoErrors();
    $m = CircleMovement::query()->first();
    $this->delete(route('workspace.circles.undo', [$this->ws, Circle::first(), $m]))->assertSessionHasErrors('circle');
    expect(CircleMovement::query()->count())->toBe(2);
});

it('still expects the turns not confirmed when the month is closed early', function () {
    ($this->create)();
    makeFor($this->ws, MonthClosure::class, ['month' => '2027-01-01', 'closed_at' => now(), 'closed_by' => $this->owner->id]);
    expect(($this->row)('2027-12')->projectedClosing)->toBe('10000.00');
});

it('supports circles where the receiver does not pay at their own turn', function () {
    ($this->create)(['pays_own_round' => null, 'contribution' => '100', 'rounds' => 5]);
    expect((string) Circle::first()->payout)->toBe('400.00')->and(collect(Circle::first()->turns())->where('type', 'contribution')->count())->toBe(4);
});

it('stops planning the turns left when the circle is ended', function () {
    ($this->create)();
    ($this->confirm)(1);
    $this->delete(route('workspace.circles.destroy', [$this->ws, Circle::first()]))->assertSessionHasErrors('circle');
    $this->post(route('workspace.circles.status', [$this->ws, Circle::first()]), ['status' => 'ended']);
    expect(($this->row)('2027-12')->projectedClosing)->toBe('8000.00');
});

it('shows its pages in both languages and can be switched off', function () {
    ($this->create)();
    foreach (['en', 'fr'] as $locale) {
        $this->owner->update(['locale' => $locale]);
        $this->get(route('workspace.circles', $this->ws))->assertOk()->assertSee('data-testid="circle-card"', false)->assertDontSee('circles.');
        $this->get(route('workspace.circles.show', [$this->ws, Circle::first()]))->assertOk()->assertSee('data-testid="circle-turn"', false)->assertDontSee('circles.states');
    }
    $this->get(route('workspace.planning', $this->ws))->assertOk()->assertSee('data-testid="month-circles"', false);
    settings()->set('features.circles', false);
    $this->get(route('workspace.circles', $this->ws))->assertNotFound();
});

it('validates and isolates circles', function () {
    ($this->create)(['my_round' => 11])->assertSessionHasErrors('my_round');
    ($this->create)(['rounds' => 1])->assertSessionHasErrors('rounds');
    ($this->create)(['contribution' => 'abc'])->assertSessionHasErrors('contribution');
    ($this->create)()->assertSessionHasNoErrors();
    $circle = Circle::first();
    $other = User::factory()->create();
    $otherWs = workspaceFor($other);
    $this->actingAs($other)->get(route('workspace.circles.show', [$this->ws, $circle]))->assertNotFound();
    $this->actingAs($other)->get(route('workspace.circles.show', [$otherWs, $circle]))->assertNotFound();
});
