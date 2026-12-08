<?php

use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Household\Models\CashWithdrawal;
use App\Modules\Household\Models\MemberPeriod;
use App\Modules\Household\Models\MonthSettlement;
use App\Modules\Household\Services\MonthSettlementService;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Livewire\QuickAdd;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/*
| Month-end closing of a shared budget. Noah contributes 3 000, Ines 2 000;
| a personal allowance of 400 and charity of 400 are shared in equal parts.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-04-10 10:00:00'));
    $this->noah = User::factory()->create(['name' => 'Noah']);
    $this->ws = workspaceFor($this->noah, ['type' => 'household', 'start_month' => '2027-01-01']);
    $this->ines = addMember($this->ws, WorkspaceMember::MEMBER, User::factory()->create(['name' => 'Ines']));
    MemberPeriod::query()->update(['from_month' => null]);
    $this->cat = makeCategory($this->ws, 'Groceries');
    $this->personal = makeCategory($this->ws, 'Montant personnel', ['equal_parts' => true]);
    $this->charity = makeCategory($this->ws, 'Contributions', ['equal_parts' => true]);
    $this->noahSalary = makeIncomeSource($this->ws, 'Salaire Noah', ['member_id' => $this->noah->id]);
    $this->inesSalary = makeIncomeSource($this->ws, 'Salaire Ines', ['member_id' => $this->ines->id]);
    $this->svc = app(MonthSettlementService::class);
});

/** Plans the usual month: contributions 3 000 / 2 000, equal parts 400 + 400. */
function planMonth($t, string $ym, string $noah = '3000.00', string $ines = '2000.00'): void
{
    foreach ([[$t->noahSalary, $noah, $t->noah], [$t->inesSalary, $ines, $t->ines]] as [$source, $amount, $member]) {
        planLine($t->ws, $source, $ym, $amount);
        PlanEntry::query()->withoutGlobalScopes()->where('income_source_id', $source->id)->whereDate('month', $ym.'-01')->update(['member_id' => $member->id]);
    }
    planLine($t->ws, $t->personal, $ym, '400.00');
    planLine($t->ws, $t->charity, $ym, '400.00');
}

function paid($t, User $by, string $amount, string $date): Transaction
{
    return spend($t->ws, $t->cat, $amount, $date, null, ['paid_by' => $by->id]);
}

function members(array $report, string $field): array
{
    return array_map(fn ($m) => $m[$field], $report['result']['members']);
}

it('closes a month under budget: Ines pays Noah back, the surplus goes to the cash box keeper', function () {
    $this->ws->forceFill(['cash_keeper_id' => $this->noah->id])->save();
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2800.00', '2027-03-05');
    paid($this, $this->ines, '1200.00', '2027-03-06');

    $r = $this->svc->compute($this->ws->fresh(), '2027-03');
    expect($r['problems'])->toBe([])
        ->and(members($r, 'due'))->toBe([$this->noah->public_id => '3000.00', $this->ines->public_id => '2000.00'])
        ->and(members($r, 'equal'))->toBe([$this->noah->public_id => '400.00', $this->ines->public_id => '400.00'])
        ->and(members($r, 'position'))->toBe([$this->noah->public_id => '200.00', $this->ines->public_id => '-400.00'])
        ->and($r['result']['transfers'])->toBe([['from' => $this->ines->public_id, 'to' => $this->noah->public_id, 'amount' => '400.00']])
        ->and($r['result']['cash_after'])->toBe('200.00');

    $this->actingAs($this->noah)->post(route('workspace.household.settlement.close', $this->ws), ['month' => '2027-03'])->assertSessionHasNoErrors();

    $s = MonthSettlement::query()->withoutGlobalScopes()->sole();
    expect((string) $s->cash_after)->toBe('200.00')->and((string) $s->deficit_after)->toBe('0.00')
        ->and($s->members()->count())->toBe(2)
        ->and($s->snapshot['result']['transfers'][0]['amount'])->toBe('400.00');

    $this->actingAs($this->ines)->get(route('workspace.household.settlement', [$this->ws, 'month' => '2027-03']))->assertOk()
        ->assertSee(__('household.settlement.transfer', ['from' => 'Ines', 'to' => 'Noah', 'amount' => Format::money('400.00', $this->ws->currency)]))
        ->assertSee(__('household.settlement.cash_member', ['amount' => Format::money('200.00', $this->ws->currency), 'name' => 'Noah']));
});

it('a closed report never changes, and the month is locked', function () {
    $this->ws->forceFill(['cash_keeper_id' => $this->noah->id])->save();
    planMonth($this, '2027-03');
    $tx = paid($this, $this->noah, '2800.00', '2027-03-05');
    paid($this, $this->ines, '1200.00', '2027-03-06');
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-03');

    expect(fn () => paid($this, $this->ines, '10.00', '2027-03-20'))->toThrow(ValidationException::class)
        ->and(fn () => $tx->update(['amount' => '1.00']))->toThrow(ValidationException::class)
        ->and(fn () => $tx->update(['occurred_on' => '2027-04-02']))->toThrow(ValidationException::class)
        ->and(fn () => $tx->delete())->toThrow(ValidationException::class);
    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(2);

    // Through the app: a clear message, nothing recorded.
    $this->actingAs($this->noah)->post(route('workspace.transactions.store', $this->ws), [
        'type' => 'expense', 'amount' => '10', 'occurred_on' => '2027-03-20', 'category' => $this->cat->public_id, 'member' => 'shared',
    ])->assertSessionHasErrors('occurred_on');

    // The next month is open; the plan changing later does not rewrite the closed report.
    paid($this, $this->noah, '10.00', '2027-04-02');
    PlanEntry::query()->withoutGlobalScopes()->whereDate('month', '2027-03-01')->where('income_source_id', $this->inesSalary->id)->update(['amount' => '1.00']);
    expect($this->svc->report($this->ws->fresh(), '2027-03')['result']['transfers'][0]['amount'])->toBe('400.00');
});

it('refuses to close while something is unclear, and says what', function () {
    planMonth($this, '2027-03');
    spend($this->ws, $this->cat, '60.00', '2027-03-04'); // no payer
    PlanEntry::query()->withoutGlobalScopes()->where('income_source_id', $this->inesSalary->id)->update(['member_id' => null]);

    $r = $this->svc->compute($this->ws->fresh(), '2027-03');
    // No payer, income without a responsible member, and how to switch from "the joint account pays".
    expect($r['problems'])->toHaveCount(3)->toContain(__('household.settlement.problems.joint_mode'));

    $this->actingAs($this->noah)->post(route('workspace.household.settlement.close', $this->ws), ['month' => '2027-03'])->assertSessionHasErrors('month');
    expect(MonthSettlement::query()->withoutGlobalScopes()->count())->toBe(0);

    $this->actingAs($this->noah)->get(route('workspace.household.settlement', [$this->ws, 'month' => '2027-03']))->assertOk()
        ->assertSee(__('household.settlement.problems_title'))->assertDontSee('data-testid="close"', false);
});

it('closes months in order, only after they end', function () {
    planMonth($this, '2027-02');
    planMonth($this, '2027-03');
    planMonth($this, '2027-04');

    expect(fn () => $this->svc->close($this->ws->fresh(), $this->noah, '2027-04'))->toThrow(ValidationException::class); // not ended

    $this->svc->close($this->ws->fresh(), $this->noah, '2027-02');
    $this->travelTo(CarbonImmutable::parse('2027-05-02'));
    expect($this->svc->compute($this->ws->fresh(), '2027-04')['problems'])->toContain(__('household.settlement.problems.previous_open', ['month' => Format::month('2027-03-01')]));
    expect(fn () => $this->svc->close($this->ws->fresh(), $this->noah, '2027-04'))->toThrow(ValidationException::class);

    $this->svc->close($this->ws->fresh(), $this->noah, '2027-03');
    expect(fn () => $this->svc->close($this->ws->fresh(), $this->noah, '2027-03'))->toThrow(ValidationException::class); // twice
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-04');
    expect(MonthSettlement::query()->withoutGlobalScopes()->count())->toBe(3);
});

it('carries a deficit as "the family owes", then a surplus pays it back first', function () {
    // February: both overspend (+200 / +100).
    planMonth($this, '2027-02');
    paid($this, $this->noah, '2800.00', '2027-02-05');
    paid($this, $this->ines, '1700.00', '2027-02-05');
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-02');
    $feb = $this->svc->report($this->ws->fresh(), '2027-02');
    expect(members($feb, 'owed_after'))->toBe([$this->noah->public_id => '200.00', $this->ines->public_id => '100.00'])
        ->and($feb['result']['transfers'])->toBe([]);

    // March: 400 of surplus repays the 300 owed; 100 left in the cash box.
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2400.00', '2027-03-05');
    paid($this, $this->ines, '1400.00', '2027-03-05');
    $mar = $this->svc->compute($this->ws->fresh(), '2027-03');
    expect(members($mar, 'owed_before'))->toBe([$this->noah->public_id => '200.00', $this->ines->public_id => '100.00'])
        ->and(members($mar, 'owed_after'))->toBe([$this->noah->public_id => '0.00', $this->ines->public_id => '0.00'])
        ->and($mar['result']['cash_after'])->toBe('100.00');
});

it('asks what to do with a surplus: some to a goal, some shared 70/30, the rest kept', function () {
    $goal = makeGoal($this->ws, 'Vacances');
    $this->ws->forceFill(['cash_keeper_id' => $this->noah->id])->save();
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2600.00', '2027-03-05');
    paid($this, $this->ines, '1200.00', '2027-03-05'); // surplus 400, all held by Ines

    $this->actingAs($this->noah)->get(route('workspace.household.settlement', [$this->ws, 'month' => '2027-03']))->assertOk()
        ->assertSee(__('household.settlement.surplus_title'));

    $close = fn (array $handOut) => $this->actingAs($this->noah)->post(route('workspace.household.settlement.close', $this->ws), ['month' => '2027-03', 'hand_out' => $handOut]);
    $close([['type' => 'share', 'amount' => '400,01', 'percents' => [$this->noah->public_id => '50', $this->ines->public_id => '50']]])->assertSessionHasErrors('hand_out');
    $close([['type' => 'share', 'amount' => '100', 'percents' => [$this->noah->public_id => '60', $this->ines->public_id => '30']]])->assertSessionHasErrors('hand_out.0.percents');
    expect(MonthSettlement::query()->withoutGlobalScopes()->count())->toBe(0);

    $close([
        ['type' => 'goal', 'amount' => '150', 'goal' => $goal->public_id],
        ['type' => 'share', 'amount' => '100', 'percents' => [$this->noah->public_id => '70', $this->ines->public_id => '30'], 'label' => 'Resto'],
        ['type' => 'share', 'amount' => ''], // empty row of the form
    ])->assertSessionHasNoErrors();

    $r = $this->svc->report($this->ws->fresh(), '2027-03')['result'];
    expect($r['surplus'])->toBe('400.00')->and($r['cash_after'])->toBe('150.00')
        ->and(collect($r['allocations'])->pluck('amount', 'to')->all())->toBe(['goal:'.$goal->public_id => '150.00', $this->noah->public_id => '70.00', $this->ines->public_id => '30.00'])
        ->and(GoalMovement::query()->withoutGlobalScopes()->where('goal_id', $goal->id)->sum('amount'))->toEqual('150.00')
        ->and(CashWithdrawal::query()->withoutGlobalScopes()->where('at_closing', true)->count())->toBe(2)
        // Ines holds the 400: 220 to Noah (his 70 + the 150 kept by him), 150 to the goal, she keeps her 30.
        // The snapshot is a MySQL JSON column, which reorders object keys: compare the fields, not the key order.
        ->and(array_map(fn ($t) => ['from' => $t['from'], 'to' => $t['to'], 'amount' => $t['amount']], $r['transfers']))->toBe([
            ['from' => $this->ines->public_id, 'to' => $this->noah->public_id, 'amount' => '220.00'],
            ['from' => $this->ines->public_id, 'to' => 'goal:'.$goal->public_id, 'amount' => '150.00'],
        ]);
});

it('takes money out of the cash box between closings, never more than it holds', function () {
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2600.00', '2027-03-05');
    paid($this, $this->ines, '1200.00', '2027-03-05');
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-03'); // cash 400
    $s = MonthSettlement::query()->withoutGlobalScopes()->sole();

    $take = fn (array $data) => $this->actingAs($this->noah)->post(route('workspace.household.cash.withdraw', $this->ws), $data);
    $take(['type' => 'share', 'amount' => '400.01', 'percents' => [$this->noah->public_id => '50', $this->ines->public_id => '50']])->assertSessionHasErrors('amount');
    $take(['type' => 'share', 'amount' => '300', 'percents' => [$this->noah->public_id => '30', $this->ines->public_id => '70'], 'label' => 'Voyage'])->assertSessionHasNoErrors();
    expect($this->svc->cash($this->ws->fresh())['amount'])->toBe('100.00');

    // April counts the withdrawal; March cannot be reopened while it exists.
    planMonth($this, '2027-04');
    expect($this->svc->compute($this->ws->fresh(), '2027-04')['result']['withdrawals'])->toBe('300.00');
    expect(fn () => $this->svc->reopen($this->ws->fresh(), $s))->toThrow(ValidationException::class);

    $w = CashWithdrawal::query()->withoutGlobalScopes()->where('at_closing', false)->sole();
    expect($w->shares()->pluck('amount', 'user_id')->map(fn ($a) => (string) $a)->all())->toBe([$this->noah->id => '90.00', $this->ines->id => '210.00']);
    $this->actingAs($this->noah)->delete(route('workspace.household.cash.cancel', [$this->ws, $w]))->assertSessionHasNoErrors();
    expect($this->svc->cash($this->ws->fresh())['amount'])->toBe('400.00');
});

it('reopens only the last closed month, undoing what its closing did', function () {
    $goal = makeGoal($this->ws);
    planMonth($this, '2027-02');
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2400.00', '2027-03-05');
    paid($this, $this->ines, '1600.00', '2027-03-05');
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-02');
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-03', [['type' => 'goal', 'amount' => '50', 'goal' => $goal->public_id]]);
    [$mar, $feb] = MonthSettlement::query()->withoutGlobalScopes()->orderByDesc('month')->get()->all();

    $this->actingAs($this->noah)->delete(route('workspace.household.settlement.reopen', [$this->ws, $feb]))->assertSessionHasErrors('month');
    $this->actingAs($this->noah)->delete(route('workspace.household.settlement.reopen', [$this->ws, $mar]))->assertSessionHasNoErrors();

    expect(MonthSettlement::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(GoalMovement::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(CashWithdrawal::query()->withoutGlobalScopes()->count())->toBe(0);
    paid($this, $this->ines, '5.00', '2027-03-20'); // unlocked again
});

it('marks a closed month as settled', function () {
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2800.00', '2027-03-05');
    paid($this, $this->ines, '1200.00', '2027-03-06');
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-03');
    $s = MonthSettlement::query()->withoutGlobalScopes()->sole();

    $this->actingAs($this->ines)->post(route('workspace.household.settlement.settled', [$this->ws, $s]))->assertSessionHasNoErrors();
    expect($s->fresh()->settled_at)->not->toBeNull()->and($s->fresh()->settled_by)->toBe($this->ines->id);
});

it('strict mode: whoever overspent makes it up the next month', function () {
    $this->ws->forceFill(['settlement_strict' => true])->save();
    planMonth($this, '2027-02');
    paid($this, $this->noah, '2600.00', '2027-02-05');
    paid($this, $this->ines, '1700.00', '2027-02-05'); // Ines +100, Noah 0
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-02');
    expect(members($this->svc->report($this->ws->fresh(), '2027-02'), 'catch_up_next'))->toBe([$this->noah->public_id => '0.00', $this->ines->public_id => '100.00']);

    planMonth($this, '2027-03');
    expect(members($this->svc->compute($this->ws->fresh(), '2027-03'), 'due'))->toBe([$this->noah->public_id => '3000.00', $this->ines->public_id => '2100.00']);
});

it('defaults the payer to whoever records the expense when each pays on their own', function () {
    $this->actingAs($this->noah)->put(route('workspace.household.settlement.settings', $this->ws), [
        'payer_default' => 'member', 'keeper' => $this->ines->public_id, 'strict' => '0',
    ])->assertSessionHasNoErrors();
    $ws = $this->ws->fresh();
    expect($ws->payer_default)->toBe('member')->and($ws->cash_keeper_id)->toBe($this->ines->id)->and($ws->settlement_strict)->toBeFalse();

    $this->actingAs($this->ines);
    Livewire\Livewire::test(QuickAdd::class, ['workspace' => $ws])
        ->assertSet('paid_by', $this->ines->public_id)
        ->set('amount', '42')->set('category', $this->cat->public_id)->call('save')->assertHasNoErrors();
    expect(Transaction::query()->withoutGlobalScopes()->latest('id')->first()->paid_by)->toBe($this->ines->id);

    // Recorded without saying who paid: the person who records it.
    $this->actingAs($this->noah)->post(route('workspace.transactions.store', $ws), [
        'type' => 'expense', 'amount' => '10', 'occurred_on' => '2027-04-02', 'category' => $this->cat->public_id, 'member' => 'shared',
    ])->assertSessionHasNoErrors();
    expect(Transaction::query()->withoutGlobalScopes()->latest('id')->first()->paid_by)->toBe($this->noah->id);

    // "Joint account" stays a choice.
    $this->actingAs($this->noah)->post(route('workspace.transactions.store', $ws), [
        'type' => 'expense', 'amount' => '11', 'occurred_on' => '2027-04-02', 'category' => $this->cat->public_id, 'member' => 'shared', 'paid_by' => 'joint',
    ])->assertSessionHasNoErrors();
    expect(Transaction::query()->withoutGlobalScopes()->latest('id')->first()->paid_by)->toBeNull();
});

it('records the usual payer of a recurring expense', function () {
    $this->ws->forceFill(['payer_default' => 'member'])->save();
    $this->actingAs($this->noah)->post(route('workspace.recurring.store', $this->ws), [
        'kind' => 'expense', 'target' => $this->cat->public_id, 'amount' => '120', 'frequency' => 'monthly',
        'anchor_date' => '2027-04-05', 'member' => 'shared', 'paid_by' => $this->ines->public_id, 'mode' => 'manual',
    ])->assertSessionHasNoErrors();
    $rule = RecurringRule::query()->withoutGlobalScopes()->latest('id')->first();
    expect($rule->paid_by)->toBe($this->ines->id);

    // Confirmed by Noah, paid by Ines as usual.
    $tx = makeFor($this->ws, Transaction::class, ['type' => 'expense', 'amount' => '120.00', 'occurred_on' => '2027-04-05', 'category_id' => $this->cat->id, 'recurring_rule_id' => $rule->id, 'created_by' => $this->noah->id]);
    expect($tx->paid_by)->toBe($this->ines->id);
});

it('is for shared spaces; members read it, planners close it', function () {
    planMonth($this, '2027-03');
    $personal = workspaceFor($this->noah, ['type' => 'personal']);
    $this->actingAs($this->noah)->get(route('workspace.household.settlement', $personal))->assertNotFound();
    $this->actingAs(User::factory()->create())->get(route('workspace.household.settlement', $this->ws))->assertNotFound();

    $this->ws->update(['members_can_edit_plan' => false]);
    $this->actingAs($this->ines)->get(route('workspace.household.settlement', $this->ws))->assertOk();
    $this->actingAs($this->ines)->post(route('workspace.household.settlement.close', $this->ws), ['month' => '2027-03'])->assertForbidden();
    $this->actingAs($this->ines)->put(route('workspace.household.settlement.settings', $this->ws), ['payer_default' => 'member'])->assertForbidden();
});

it('marks a category as shared in equal parts', function () {
    $this->actingAs($this->noah)->put(route('workspace.categories.update', [$this->ws, $this->cat]), [
        'name' => 'Groceries', 'icon' => 'cart', 'color' => $this->cat->color, 'equal_parts' => '1',
    ])->assertSessionHasNoErrors();
    expect($this->cat->fresh()->equal_parts)->toBeTrue();
});

/* Fixes of the review (docs/revue-cloture-mois.md). */

it('leaves out an expense for one member: it is personal, not family spending', function () {
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2800.00', '2027-03-05');
    paid($this, $this->ines, '1200.00', '2027-03-06');
    spend($this->ws, $this->cat, '300.00', '2027-03-07', $this->noah, ['paid_by' => $this->noah->id]); // Noah's gym

    $r = $this->svc->compute($this->ws->fresh(), '2027-03');
    expect(members($r, 'paid'))->toBe([$this->noah->public_id => '2800.00', $this->ines->public_id => '1200.00'])
        ->and(members($r, 'position'))->toBe([$this->noah->public_id => '200.00', $this->ines->public_id => '-400.00'])
        ->and($r['result']['cash_after'])->toBe('200.00');
});

it('counts an equal-parts line planned for one member as theirs alone', function () {
    planMonth($this, '2027-03');
    // The allowance is planned for Ines only (150), the charity stays shared (400).
    PlanEntry::query()->withoutGlobalScopes()->where('category_id', $this->personal->id)->update(['member_id' => $this->ines->id, 'amount' => '150.00']);

    $r = $this->svc->compute($this->ws->fresh(), '2027-03');
    expect(members($r, 'equal'))->toBe([$this->noah->public_id => '200.00', $this->ines->public_id => '350.00'])
        ->and($r['result']['totals']['equal'])->toBe('550.00');
});

it('applies the usual payer of a recurring expense even when the joint account pays by default', function () {
    expect($this->ws->fresh()->payer_default)->toBe('joint');
    $this->actingAs($this->noah)->post(route('workspace.recurring.store', $this->ws), [
        'kind' => 'expense', 'target' => $this->cat->public_id, 'amount' => '120', 'frequency' => 'monthly',
        'anchor_date' => '2027-04-05', 'member' => 'shared', 'paid_by' => $this->ines->public_id, 'mode' => 'auto',
    ])->assertSessionHasNoErrors();
    $rule = RecurringRule::query()->withoutGlobalScopes()->latest('id')->first();

    $auto = makeFor($this->ws, Transaction::class, ['type' => 'expense', 'amount' => '120.00', 'occurred_on' => '2027-04-05', 'category_id' => $this->cat->id, 'recurring_rule_id' => $rule->id, 'created_by' => $this->noah->id]);
    $other = makeFor($this->ws, Transaction::class, ['type' => 'expense', 'amount' => '9.00', 'occurred_on' => '2027-04-05', 'category_id' => $this->cat->id, 'created_by' => $this->noah->id]);
    expect($auto->paid_by)->toBe($this->ines->id)->and($other->paid_by)->toBeNull();
});

it('says how to switch when the joint account pays and expenses have no payer', function () {
    planMonth($this, '2027-03');
    spend($this->ws, $this->cat, '50.00', '2027-03-05');

    expect($this->svc->compute($this->ws->fresh(), '2027-03')['problems'])->toContain(__('household.settlement.problems.joint_mode'));
    $this->ws->forceFill(['payer_default' => 'member'])->save();
    expect($this->svc->compute($this->ws->fresh(), '2027-03')['problems'])->not->toContain(__('household.settlement.problems.joint_mode'));
});

it('reopening opens the planning month again, unless it was closed before', function () {
    $planning = app(PlanningService::class);
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2800.00', '2027-03-05');
    paid($this, $this->ines, '1200.00', '2027-03-06');
    $march = CarbonImmutable::parse('2027-03-01');

    $this->actingAs($this->noah)->post(route('workspace.household.settlement.close', $this->ws), ['month' => '2027-03'])->assertSessionHasNoErrors();
    expect($planning->isClosed($this->ws, $march))->toBeTrue();
    $s = MonthSettlement::query()->withoutGlobalScopes()->sole();
    $this->actingAs($this->noah)->delete(route('workspace.household.settlement.reopen', [$this->ws, $s]))->assertSessionHasNoErrors();
    expect($planning->isClosed($this->ws, $march))->toBeFalse();

    // A correction through the app goes through without "reopen / save anyway".
    $this->actingAs($this->ines)->post(route('workspace.transactions.store', $this->ws), [
        'type' => 'expense', 'amount' => '5', 'occurred_on' => '2027-03-20', 'category' => $this->cat->public_id, 'member' => 'shared', 'paid_by' => $this->ines->public_id,
    ])->assertSessionHasNoErrors();

    // Closed in the plan before the settlement: it stays closed after reopening.
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-03');
    $this->svc->reopen($this->ws->fresh(), MonthSettlement::query()->withoutGlobalScopes()->sole());
    $planning->closeMonth($this->ws, $march, $this->noah);
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-03');
    $this->svc->reopen($this->ws->fresh(), MonthSettlement::query()->withoutGlobalScopes()->sole());
    expect($planning->isClosed($this->ws, $march))->toBeTrue();
});

it('re-closing after a reopen gives the same figures, with no double goal contribution', function () {
    $goal = makeGoal($this->ws, 'Vacances');
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2400.00', '2027-03-05');
    paid($this, $this->ines, '1600.00', '2027-03-06'); // surplus 200
    $handOut = [['type' => 'goal', 'amount' => '50', 'goal' => $goal->public_id]];

    $this->svc->close($this->ws->fresh(), $this->noah, '2027-03', $handOut);
    $first = MonthSettlement::query()->withoutGlobalScopes()->sole()->snapshot['result'];
    $this->svc->reopen($this->ws->fresh(), MonthSettlement::query()->withoutGlobalScopes()->sole());
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-03', $handOut);
    $second = MonthSettlement::query()->withoutGlobalScopes()->sole()->snapshot['result'];

    expect($second['members'])->toEqual($first['members'])
        ->and($second['cash_after'])->toBe('150.00')
        ->and(GoalMovement::query()->withoutGlobalScopes()->where('goal_id', $goal->id)->count())->toBe(1)
        ->and(GoalMovement::query()->withoutGlobalScopes()->where('goal_id', $goal->id)->sum('amount'))->toEqual('50.00');
});

it('hands the cash box over from the previous keeper when the keeper changes', function () {
    $this->ws->forceFill(['cash_keeper_id' => $this->noah->id])->save();
    planMonth($this, '2027-02');
    paid($this, $this->noah, '2400.00', '2027-02-05');
    paid($this, $this->ines, '1600.00', '2027-02-05'); // surplus 200, held by Noah, kept by Noah
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-02');

    $this->ws->forceFill(['cash_keeper_id' => $this->ines->id])->save();
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2600.00', '2027-03-05');
    paid($this, $this->ines, '1600.00', '2027-03-05'); // balanced month

    $r = $this->svc->compute($this->ws->fresh(), '2027-03')['result'];
    expect($r['cash_after'])->toBe('200.00')
        ->and($r['transfers'])->toBe([['from' => $this->noah->public_id, 'to' => $this->ines->public_id, 'amount' => '200.00']]);
});

it('refuses to delete a goal contribution that came from the cash box', function () {
    $goal = makeGoal($this->ws, 'Vacances');
    planMonth($this, '2027-03');
    paid($this, $this->noah, '2400.00', '2027-03-05');
    paid($this, $this->ines, '1600.00', '2027-03-06');
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-03', [['type' => 'goal', 'amount' => '50', 'goal' => $goal->public_id]]);
    $movement = GoalMovement::query()->withoutGlobalScopes()->sole();

    $this->actingAs($this->noah)->delete(route('workspace.goals.movements.destroy', [$this->ws, $goal, $movement]))->assertSessionHasErrors('movement');
    expect($movement->fresh())->not->toBeNull()
        ->and($this->svc->cash($this->ws->fresh())['amount'])->toBe('150.00');
});

it('does not let what the family owes a deleted account vanish', function () {
    planMonth($this, '2027-02');
    paid($this, $this->noah, '2600.00', '2027-02-05');
    paid($this, $this->ines, '2100.00', '2027-02-05'); // the family owes Ines 500
    $this->svc->close($this->ws->fresh(), $this->noah, '2027-02');
    $row = MonthSettlement::query()->withoutGlobalScopes()->sole()->members()->where('user_id', $this->ines->id)->sole();
    expect((string) $row->owed_after)->toBe('500.00');

    // What the foreign key does when the account is deleted: the row stays, without its user.
    $row->forceFill(['user_id' => null])->save();
    planMonth($this, '2027-03');
    expect($this->svc->compute($this->ws->fresh(), '2027-03')['problems'])
        ->toContain(__('household.settlement.problems.carried_not_member', ['name' => __('household.settlement.former_member')]));
});

it('never reaches a closing or a withdrawal of another space through the URL', function () {
    $other = workspaceFor($this->noah, ['type' => 'household', 'start_month' => '2027-01-01']);
    $foreign = makeFor($other, MonthSettlement::class, ['month' => '2027-03-01', 'strict' => false, 'cash_before' => '0', 'withdrawals' => '0', 'surplus' => '0', 'cash_after' => '100', 'deficit_after' => '0', 'snapshot' => [], 'closed_at' => now()]);
    $w = makeFor($other, CashWithdrawal::class, ['month' => '2027-04-01', 'amount' => '10.00']);

    $this->actingAs($this->noah)->post(route('workspace.household.settlement.settled', [$this->ws, $foreign]))->assertNotFound();
    $this->actingAs($this->noah)->delete(route('workspace.household.settlement.reopen', [$this->ws, $foreign]))->assertNotFound();
    $this->actingAs($this->noah)->delete(route('workspace.household.cash.cancel', [$this->ws, $w]))->assertNotFound();
    expect($foreign->fresh()->settled_at)->toBeNull()->and($w->fresh())->not->toBeNull();
});
