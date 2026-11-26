<?php

use App\Modules\Debts\Services\DebtService;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\BalanceAdjustment;
use App\Modules\Shared\Support\Format;
use App\Modules\Wealth\Models\Asset;
use App\Modules\Wealth\Models\Reconciliation;
use App\Modules\Wealth\Services\WealthService;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
    $this->owner = User::factory()->create();
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01', 'opening_balance' => '1000.00']);
});

function addAsset($test, string $name, string $kind, string $value, string $month): Asset
{
    $test->actingAs($test->owner)->post(route('workspace.wealth.assets.store', $test->ws), ['name' => $name, 'kind' => $kind, 'value' => $value, 'month' => $month])
        ->assertSessionHasNoErrors()->assertRedirect();

    return Asset::query()->withoutGlobalScopes()->latest('id')->first();
}

it('computes the net worth month by month: assets minus what I owe', function () {
    $house = addAsset($this, 'Maison', 'house', '300 000', '2027-01');
    $bank = addAsset($this, 'Compte courant', 'checking', '2 000,50', '2027-01');
    $this->actingAs($this->owner)->post(route('workspace.wealth.values.store', [$this->ws, $bank]), ['value' => '2500', 'month' => '2027-03'])->assertSessionHasNoErrors();

    // A loan of 1000 in February, 300 repaid in March; money lent to me is not added.
    $debts = app(DebtService::class);
    $loan = $debts->create($this->ws, $this->owner, ['direction' => 'i_owe', 'person_name' => 'Banque', 'amount' => '1000.00', 'started_on' => '2027-02-01']);
    $debts->addPayment($this->ws, $loan, $this->owner, '300.00', '2027-03-02');
    $debts->create($this->ws, $this->owner, ['direction' => 'owed_to_me', 'person_name' => 'Paul', 'amount' => '400.00', 'started_on' => '2027-02-01']);

    $h = app(WealthService::class)->history($this->ws->fresh());
    expect(array_keys($h))->toBe(['2027-01', '2027-02', '2027-03'])
        ->and($h['2027-01']['net'])->toBe('302000.50')
        ->and($h['2027-02']['liabilities'])->toBe('1000.00')
        ->and($h['2027-02']['net'])->toBe('301000.50')
        ->and($h['2027-03'])->toMatchArray(['assets' => '302500.00', 'liabilities' => '700.00', 'net' => '301800.00']);

    $this->actingAs($this->owner)->get(route('workspace.wealth', $this->ws))->assertOk()
        ->assertSee('Maison')->assertSeeInOrder([__('wealth.net_worth'), '301'])->assertSee(__('wealth.history'));

    // The dashboard shows one compact figure only.
    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertOk()->assertSee('data-testid="dashboard-net-worth"', false);
});

it('stops counting a sold asset and hides the dashboard card without values', function () {
    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertOk()->assertDontSee('data-testid="dashboard-net-worth"', false);
    $car = addAsset($this, 'Auto', 'vehicle', '12000', '2027-01');
    $this->actingAs($this->owner)->post(route('workspace.wealth.assets.archive', [$this->ws, $car]))->assertRedirect();
    expect(app(WealthService::class)->current($this->ws)['assets'])->toBe('0.00');
});

it('reconciles with the bank: the difference becomes an adjustment, history kept', function () {
    spend($this->ws, makeCategory($this->ws), '150.00', '2027-03-05');
    expect(engineFor($this->ws, '2027-03-10')->month('2027-03')->actualClosing)->toBe('850.00');

    // The bank shows 812,40: −37,60 adjustment, the app now matches the bank.
    $this->actingAs($this->owner)->post(route('workspace.wealth.reconcile', $this->ws), ['statement_balance' => '812,40', 'month' => '2027-03'])
        ->assertSessionHasNoErrors()->assertSessionHas('toast');
    $rec = Reconciliation::query()->withoutGlobalScopes()->latest('id')->first();
    expect($rec->app_balance)->toBe('850.00')->and($rec->difference)->toBe('-37.60')
        ->and($rec->balance_adjustment_id)->not->toBeNull()
        ->and(BalanceAdjustment::query()->withoutGlobalScopes()->find($rec->balance_adjustment_id)->amount)->toBe('-37.60')
        ->and(engineFor($this->ws, '2027-03-10')->month('2027-03')->actualClosing)->toBe('812.40');

    // Again with the same figure: everything matches, no new adjustment.
    $this->actingAs($this->owner)->post(route('workspace.wealth.reconcile', $this->ws), ['statement_balance' => '812.40'])->assertSessionHasNoErrors();
    expect(Reconciliation::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(BalanceAdjustment::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(Reconciliation::query()->withoutGlobalScopes()->latest('id')->first()->difference)->toBe('0.00');

    $this->actingAs($this->owner)->get(route('workspace.wealth', $this->ws))->assertOk()
        ->assertSee(__('wealth.reconcile.last', ['date' => Format::date('2027-03-10')]))->assertSee('data-testid="reconciliations"', false);

    // Undo removes the adjustment too.
    $this->actingAs($this->owner)->delete(route('workspace.wealth.reconcile.destroy', [$this->ws, $rec]))->assertRedirect();
    expect(BalanceAdjustment::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(engineFor($this->ws, '2027-03-10')->month('2027-03')->actualClosing)->toBe('850.00');
});

it('reconciles a past month and updates the linked account value', function () {
    $bank = addAsset($this, 'Compte', 'checking', '900', '2027-01');
    $this->actingAs($this->owner)->post(route('workspace.wealth.reconcile', $this->ws), ['statement_balance' => '1 050', 'month' => '2027-01', 'asset' => $bank->public_id])
        ->assertSessionHasNoErrors();
    $r = engineFor($this->ws, '2027-03-10');
    expect($r->month('2027-01')->actualClosing)->toBe('1050.00')->and($r->month('2027-03')->actualClosing)->toBe('1050.00')
        ->and(app(WealthService::class)->history($this->ws)['2027-01']['by_asset'][$bank->public_id])->toBe('1050.00');

    // Before the start of the budget: refused.
    $this->actingAs($this->owner)->post(route('workspace.wealth.reconcile', $this->ws), ['statement_balance' => '10', 'month' => '2026-12'])->assertSessionHasErrors('month');
});

it('keeps each workspace to itself and lets only planners change it', function () {
    $member = addMember($this->ws, WorkspaceMember::MEMBER);
    $this->ws->update(['members_can_edit_plan' => false]);
    $this->actingAs($member)->get(route('workspace.wealth', $this->ws))->assertOk();
    $this->actingAs($member)->post(route('workspace.wealth.reconcile', $this->ws), ['statement_balance' => '1'])->assertForbidden();
    $this->actingAs($member)->post(route('workspace.wealth.assets.store', $this->ws), ['name' => 'X', 'kind' => 'other', 'value' => '1'])->assertForbidden();

    $stranger = User::factory()->create();
    $this->actingAs($stranger)->get(route('workspace.wealth', $this->ws))->assertNotFound();

    $asset = addAsset($this, 'Maison', 'house', '1', '2027-03');
    $other = workspaceFor($stranger);
    $this->actingAs($stranger)->post(route('workspace.wealth.values.store', [$other, $asset]), ['value' => '5'])->assertNotFound();
});

it('says which later reconciliations must be redone after an earlier adjustment', function () {
    $this->actingAs($this->owner)->post(route('workspace.wealth.reconcile', $this->ws), ['statement_balance' => '1000', 'month' => '2027-03'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('workspace.wealth.reconcile', $this->ws), ['statement_balance' => '900', 'month' => '2027-01'])
        ->assertSessionHas('toast', fn ($t) => str_contains($t, __('wealth.reconcile.redo', ['months' => Format::month('2027-03-01')])));
});
