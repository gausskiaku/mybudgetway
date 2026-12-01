<?php

use App\Modules\Engine\VarianceBreakdown;
use App\Modules\Household\Models\HouseholdSettlement;
use App\Modules\Household\Models\MemberPeriod;
use App\Modules\Household\Services\SplitService;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Ledger\Livewire\QuickAdd;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
    $this->noah = User::factory()->create(['name' => 'Noah']);
    $this->ws = workspaceFor($this->noah, ['type' => 'household', 'start_month' => '2027-01-01']);
    $this->ines = addMember($this->ws, WorkspaceMember::MEMBER, User::factory()->create(['name' => 'Ines']));
    // They share since the beginning of the space.
    MemberPeriod::query()->update(['from_month' => null]);
    $this->cat = makeCategory($this->ws);
});

function setRule($test, string $mode, array $values = [])
{
    return $test->actingAs($test->noah)->put(route('workspace.household.rule', $test->ws), [
        'mode' => $mode,
        'values' => [$test->noah->public_id => $values[0] ?? null, $test->ines->public_id => $values[1] ?? null],
    ]);
}

it('splits half and half and says who owes whom, then records the settlement', function () {
    spend($this->ws, $this->cat, '340.00', '2027-03-02', null, ['paid_by' => $this->noah->id]);
    spend($this->ws, $this->cat, '100.00', '2027-03-03', null, ['paid_by' => $this->ines->id]);
    spend($this->ws, $this->cat, '60.00', '2027-03-04'); // joint account
    spend($this->ws, $this->cat, '999.00', '2027-03-04', $this->ines, ['paid_by' => $this->ines->id]); // Ines's own expense

    $m = app(SplitService::class)->month($this->ws, '2027-03');
    expect($m['total'])->toBe('500.00')->and($m['joint'])->toBe('60.00')
        ->and(collect($m['members'])->pluck('balance', 'name')->all())->toBe(['Noah' => '120.00', 'Ines' => '-120.00'])
        ->and($m['transfers'][0])->toMatchArray(['from_name' => 'Ines', 'to_name' => 'Noah', 'amount' => '120.00']);

    $this->actingAs($this->ines)->get(route('workspace.household', $this->ws))->assertOk()
        ->assertSee(__('household.paid_more', ['name' => 'Noah', 'amount' => Format::money('120.00', $this->ws->currency)]));

    $this->actingAs($this->ines)->post(route('workspace.household.settle', $this->ws), ['month' => '2027-03'])->assertSessionHas('toast', __('household.settled'));
    expect(HouseholdSettlement::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(app(SplitService::class)->month($this->ws, '2027-03')['transfers'])->toBe([])
        // A settlement is between people: the space's balance does not move.
        ->and(engineFor($this->ws, '2027-03-10')->month('2027-03')->actualClosing)->toBe('-60.00'); // only the joint account paid 60
});

it('uses typed percentages, refusing a total other than 100', function () {
    setRule($this, 'percent', ['40', '50'])->assertSessionHasErrors('values');
    setRule($this, 'percent', ['40', '60'])->assertSessionHasNoErrors();
    spend($this->ws, $this->cat, '1000.00', '2027-03-02', null, ['paid_by' => $this->noah->id]);

    $m = app(SplitService::class)->month($this->ws->fresh(), '2027-03');
    expect(collect($m['members'])->pluck('share', 'name')->all())->toBe(['Noah' => '400.00', 'Ines' => '600.00'])
        ->and(collect($m['members'])->pluck('balance', 'name')->all())->toBe(['Noah' => '600.00', 'Ines' => '-600.00']);
});

it('splits in proportion to the incomes entered for each member', function () {
    setRule($this, 'income', ['5 000', '3 000'])->assertSessionHasNoErrors();
    spend($this->ws, $this->cat, '800.00', '2027-03-02', null, ['paid_by' => $this->ines->id]);

    $m = app(SplitService::class)->month($this->ws->fresh(), '2027-03');
    expect($m['percentages'])->toBe([$this->noah->public_id => '62.50', $this->ines->public_id => '37.50'])
        ->and(collect($m['members'])->pluck('balance', 'name')->all())->toBe(['Noah' => '-500.00', 'Ines' => '500.00']);
});

it('derives the shares from fixed contributions (2300 and 1650) and shows them', function () {
    setRule($this, 'fixed', ['2300', ''])->assertSessionHasErrors('values');
    setRule($this, 'fixed', ['2300', '1650'])->assertSessionHasNoErrors();
    spend($this->ws, $this->cat, '1000.00', '2027-03-02', null, ['paid_by' => $this->ines->id]);

    $m = app(SplitService::class)->month($this->ws->fresh(), '2027-03');
    expect($m['percentages'])->toBe([$this->noah->public_id => '58.23', $this->ines->public_id => '41.77'])
        ->and(collect($m['members'])->pluck('share', 'name')->all())->toBe(['Noah' => '582.28', 'Ines' => '417.72'])
        ->and(collect($m['members'])->pluck('balance', 'name')->all())->toBe(['Noah' => '-582.28', 'Ines' => '582.28']);

    $this->actingAs($this->noah)->get(route('workspace.household', $this->ws))->assertOk()->assertSee('58.23 %')->assertSee('41.77 %');
});

it('records who paid from the quick add and the edit form', function () {
    $this->actingAs($this->ines)->put(route('workspace.transactions.update', [$this->ws, $tx = spend($this->ws, $this->cat, '10.00', '2027-03-02')]), [
        'type' => 'expense', 'amount' => '10', 'occurred_on' => '2027-03-02', 'category' => $this->cat->public_id, 'member' => 'shared', 'paid_by' => $this->ines->public_id,
    ])->assertForbidden(); // a member edits only their own transactions

    $this->actingAs($this->noah)->put(route('workspace.transactions.update', [$this->ws, $tx]), [
        'type' => 'expense', 'amount' => '10', 'occurred_on' => '2027-03-02', 'category' => $this->cat->public_id, 'member' => 'shared', 'paid_by' => $this->ines->public_id,
    ])->assertSessionHasNoErrors();
    expect($tx->fresh()->paid_by)->toBe($this->ines->id);

    $this->actingAs($this->noah)->put(route('workspace.transactions.update', [$this->ws, $tx]), [
        'type' => 'expense', 'amount' => '10', 'occurred_on' => '2027-03-02', 'category' => $this->cat->public_id, 'member' => 'shared', 'paid_by' => 'joint',
    ])->assertSessionHasNoErrors();
    expect($tx->fresh()->paid_by)->toBeNull();

    $this->actingAs($this->noah)->put(route('workspace.transactions.update', [$this->ws, $tx]), [
        'type' => 'expense', 'amount' => '10', 'occurred_on' => '2027-03-02', 'category' => $this->cat->public_id, 'paid_by' => User::factory()->create()->public_id,
    ])->assertSessionHasErrors('paid_by');
});

it('is only for shared spaces, read by every member, changed by planners', function () {
    $personal = workspaceFor($this->noah, ['type' => 'personal']);
    $this->actingAs($this->noah)->get(route('workspace.household', $personal))->assertNotFound();

    $this->ws->update(['members_can_edit_plan' => false]);
    $this->actingAs($this->ines)->get(route('workspace.household', $this->ws))->assertOk();
    $this->actingAs($this->ines)->put(route('workspace.household.rule', $this->ws), ['mode' => 'equal'])->assertForbidden();
    $this->actingAs(User::factory()->create())->get(route('workspace.household', $this->ws))->assertNotFound();
    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('quick add records who paid, the joint account by default', function () {
    $this->actingAs($this->ines);
    Livewire\Livewire::test(QuickAdd::class, ['workspace' => $this->ws])
        ->assertSet('paid_by', 'joint')
        ->set('amount', '42')->set('category', $this->cat->public_id)->call('save')->assertHasNoErrors();
    expect(Transaction::query()->withoutGlobalScopes()->latest('id')->first()->paid_by)->toBeNull();

    setRule($this, 'equal')->assertSessionHasNoErrors();
    $this->actingAs($this->ines);
    Livewire\Livewire::test(QuickAdd::class, ['workspace' => $this->ws->fresh()])
        ->assertSet('paid_by', 'joint')->set('paid_by', $this->ines->public_id)
        ->set('amount', '10')->set('category', $this->cat->public_id)->call('save')->assertHasNoErrors();
    expect(Transaction::query()->withoutGlobalScopes()->latest('id')->first()->paid_by)->toBe($this->ines->id);
});

it('spending paid personally by a member does not lower the joint account', function () {
    spend($this->ws, $this->cat, '340.00', '2027-03-02', null, ['paid_by' => $this->noah->id]);
    spend($this->ws, $this->cat, '60.00', '2027-03-04');
    $mar = engineFor($this->ws, '2027-03-10')->month('2027-03');
    expect($mar->actualExpenses)->toBe('400.00')          // household spending
        ->and($mar->memberPaid)->toBe('340.00')
        ->and($mar->actualClosing)->toBe('-60.00')        // only the joint account paid 60
        ->and($mar->projectedClosing)->toBe('-60.00');
    $v = VarianceBreakdown::compute(app(LedgerReader::class)->input($this->ws->fresh(), null, CarbonImmutable::parse('2027-03-10')), '2027-03');
    expect($v['member_paid'])->toBe('340.00')->and($v['check'])->toBe('0.00');
});

it('keeps a running balance across months, counts money paid in, and never reopens a settled month', function () {
    // February: Noah pays 200 with his card. Ines pays 300 into the joint account.
    spend($this->ws, $this->cat, '200.00', '2027-02-10', null, ['paid_by' => $this->noah->id]);
    earn($this->ws, '300.00', '2027-02-01', null, ['member_id' => $this->ines->id]);
    $feb = app(SplitService::class)->month($this->ws, '2027-02');
    expect(collect($feb['members'])->pluck('contributed', 'name')->all())->toBe(['Noah' => '0.00', 'Ines' => '300.00'])
        ->and(collect($feb['members'])->pluck('balance', 'name')->all())->toBe(['Noah' => '-50.00', 'Ines' => '50.00']);

    // Not settled: March adds to it (Noah pays 100 more).
    spend($this->ws, $this->cat, '100.00', '2027-03-03', null, ['paid_by' => $this->noah->id]);
    $mar = app(SplitService::class)->month($this->ws, '2027-03');
    expect(collect($mar['members'])->pluck('balance', 'name')->all())->toBe(['Noah' => '0.00', 'Ines' => '0.00'])
        ->and($mar['transfers'])->toBe([]);

    // Settle February alone, then change the rule in March: February stays settled.
    app(SplitService::class)->settle($this->ws, $this->noah, '2027-02');
    setRule($this, 'percent', ['40', '60'])->assertSessionHasNoErrors();
    expect(app(SplitService::class)->rule($this->ws, '2027-02')['mode'])->toBe('equal')   // before the first rule: half and half
        ->and(app(SplitService::class)->cumulative($this->ws, '2027-02')['balances'])->toBe([$this->noah->public_id => '0.00', $this->ines->public_id => '0.00']);

    setRule($this, 'equal')->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2027-04-02 10:00:00'));
    setRule($this, 'fixed', ['2300', '1650'])->assertSessionHasNoErrors();
    expect(app(SplitService::class)->rule($this->ws, '2027-03')['mode'])->toBe('equal')
        ->and(app(SplitService::class)->rule($this->ws, '2027-04')['mode'])->toBe('fixed');
});
