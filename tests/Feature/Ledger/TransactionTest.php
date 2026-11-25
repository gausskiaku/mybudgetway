<?php

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Livewire\QuickAdd;
use App\Modules\Ledger\Models\MerchantRule;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-15 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Owner Person']);
    $this->ws = workspaceFor($this->owner, ['start_month' => '2027-01-01']);
    $this->groceries = makeCategory($this->ws, 'Groceries');
});

function txPayload(array $overrides = []): array
{
    return array_merge(['type' => 'expense', 'amount' => '42.50', 'occurred_on' => '2027-03-14', 'member' => 'shared'], $overrides);
}

it('adds an expense and accepts 12+8+30 as the amount', function () {
    $this->actingAs($this->owner)
        ->post(route('workspace.transactions.store', $this->ws), txPayload(['amount' => '12+8+30', 'category' => $this->groceries->public_id]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('undo_url');

    $tx = Transaction::query()->withoutGlobalScopes()->sole();
    expect($tx->amount)->toBe('50.00')->and($tx->created_by)->toBe($this->owner->id)->and($tx->member_id)->toBeNull();

    $m = engineFor($this->ws, '2027-03-15')->month('2027-03');
    expect($m->actualExpenses)->toBe('50.00')
        ->and($m->categories[(string) $this->groceries->id]->actual)->toBe('50.00');
});

it('accepts French decimal commas', function () {
    $this->actingAs($this->owner)
        ->post(route('workspace.transactions.store', $this->ws), txPayload(['amount' => '1 234,56', 'category' => $this->groceries->public_id]))
        ->assertSessionHasNoErrors();
    expect(Transaction::query()->withoutGlobalScopes()->sole()->amount)->toBe('1234.56');
});

it('validates the amount, the category and the member', function () {
    $other = User::factory()->create();
    $foreignCategory = makeCategory(workspaceFor($other), 'Foreign');

    $this->actingAs($this->owner)->post(route('workspace.transactions.store', $this->ws), txPayload(['amount' => 'abc', 'category' => $this->groceries->public_id]))->assertSessionHasErrors('amount');
    $this->actingAs($this->owner)->post(route('workspace.transactions.store', $this->ws), txPayload(['amount' => '0', 'category' => $this->groceries->public_id]))->assertSessionHasErrors('amount');
    $this->actingAs($this->owner)->post(route('workspace.transactions.store', $this->ws), txPayload(['category' => $foreignCategory->public_id]))->assertSessionHasErrors('category');
    $this->actingAs($this->owner)->post(route('workspace.transactions.store', $this->ws), txPayload(['category' => $this->groceries->public_id, 'member' => $other->public_id]))->assertSessionHasErrors('member');
    $this->actingAs($this->owner)->post(route('workspace.transactions.store', $this->ws), txPayload(['category' => $this->groceries->public_id, 'occurred_on' => '2026-12-31']))->assertSessionHasErrors('occurred_on');

    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('case 17: attributes transactions to a member or to the household', function () {
    $partner = addMember($this->ws, WorkspaceMember::MEMBER);

    $this->actingAs($this->owner)->post(route('workspace.transactions.store', $this->ws), txPayload(['category' => $this->groceries->public_id, 'member' => $this->owner->public_id, 'amount' => '10']));
    $this->actingAs($partner)->post(route('workspace.transactions.store', $this->ws), txPayload(['category' => $this->groceries->public_id, 'member' => $partner->public_id, 'amount' => '20']));
    $this->actingAs($partner)->post(route('workspace.transactions.store', $this->ws), txPayload(['category' => $this->groceries->public_id, 'member' => 'shared', 'amount' => '30']));

    $byMember = Transaction::query()->withoutGlobalScopes()->get()->groupBy(fn ($t) => $t->member_id ?? 'shared')->map->count();
    expect($byMember[$this->owner->id])->toBe(1)->and($byMember[$partner->id])->toBe(1)->and($byMember['shared'])->toBe(1);

    // Filter by member in the list.
    $this->actingAs($this->owner)->get(route('workspace.transactions', [$this->ws, 'member' => $partner->public_id]))
        ->assertOk()->assertSee('20.00')->assertDontSee('30.00');
    $this->actingAs($this->owner)->get(route('workspace.transactions', [$this->ws, 'member' => 'shared']))
        ->assertSee('30.00')->assertDontSee('20.00');

    // All three count in the shared budget.
    expect(engineFor($this->ws, '2027-03-15')->month('2027-03')->actualExpenses)->toBe('60.00');
});

it('lets members edit only their own transactions; owners and admins edit all', function () {
    $member = addMember($this->ws, WorkspaceMember::MEMBER);
    $admin = addMember($this->ws, WorkspaceMember::ADMIN);
    $ownerTx = spend($this->ws, $this->groceries, '10', '2027-03-10', null, ['created_by' => $this->owner->id]);
    $memberTx = spend($this->ws, $this->groceries, '20', '2027-03-10', null, ['created_by' => $member->id]);
    $payload = txPayload(['category' => $this->groceries->public_id, 'amount' => '99']);

    $this->actingAs($member)->put(route('workspace.transactions.update', [$this->ws, $ownerTx]), $payload)->assertForbidden();
    $this->actingAs($member)->delete(route('workspace.transactions.destroy', [$this->ws, $ownerTx]))->assertForbidden();
    $this->actingAs($member)->put(route('workspace.transactions.update', [$this->ws, $memberTx]), $payload)->assertSessionHasNoErrors();
    $this->actingAs($admin)->put(route('workspace.transactions.update', [$this->ws, $ownerTx]), $payload)->assertSessionHasNoErrors();

    expect($ownerTx->fresh()->amount)->toBe('99.00')->and($memberTx->fresh()->amount)->toBe('99.00');
});

it('deletes with undo (soft delete) and duplicates', function () {
    $tx = spend($this->ws, $this->groceries, '75', '2027-03-10', null, ['created_by' => $this->owner->id]);

    $this->actingAs($this->owner)->delete(route('workspace.transactions.destroy', [$this->ws, $tx]))
        ->assertSessionHas('undo_url', route('workspace.transactions.restore', [$this->ws, $tx]));
    expect(engineFor($this->ws, '2027-03-15')->month('2027-03')->actualExpenses)->toBe('0.00')
        ->and(Transaction::withTrashed()->withoutGlobalScopes()->find($tx->id))->not->toBeNull();

    $this->actingAs($this->owner)->post(route('workspace.transactions.restore', [$this->ws, $tx]))->assertSessionHasNoErrors();
    expect(engineFor($this->ws, '2027-03-15')->month('2027-03')->actualExpenses)->toBe('75.00');

    $this->actingAs($this->owner)->post(route('workspace.transactions.duplicate', [$this->ws, $tx]));
    expect(Transaction::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(engineFor($this->ws, '2027-03-15')->month('2027-03')->actualExpenses)->toBe('150.00');
});

it('learns merchants and suggests their category', function () {
    $this->actingAs($this->owner)->post(route('workspace.transactions.store', $this->ws), txPayload(['category' => $this->groceries->public_id, 'merchant' => 'Corner Market']));

    expect(MerchantRule::query()->withoutGlobalScopes()->sole()->merchant_key)->toBe('corner market');

    $this->actingAs($this->owner)->getJson(route('workspace.transactions.suggest', [$this->ws, 'merchant' => 'CORNER  market']))
        ->assertOk()->assertJson(['category' => ['id' => $this->groceries->public_id, 'name' => 'Groceries']]);
});

it('scenario F: income received below the plan updates the actual balance, the plan keeps the expected amount', function () {
    $salary = makeIncomeSource($this->ws);
    $entry = planLine($this->ws, $salary, '2027-03', '4000');

    $this->actingAs($this->owner)->post(route('workspace.income.receive', [$this->ws, $entry]), ['amount' => '3850', 'occurred_on' => '2027-03-14'])
        ->assertSessionHasNoErrors();

    expect($entry->fresh()->status)->toBe(PlanEntry::RECEIVED)
        ->and($entry->fresh()->amount)->toBe('4000.00');

    $m = engineFor($this->ws, '2027-03-15')->month('2027-03');
    expect($m->plannedIncome)->toBe('4000.00')
        ->and($m->actualIncome)->toBe('3850.00')
        ->and($m->actualClosing)->toBe('3850.00')
        ->and($m->plannedClosing)->toBe('4000.00')
        ->and($m->stillExpectedIncome)->toBe('0.00');

    // Deleting the receipt puts the line back to "expected".
    $tx = Transaction::query()->withoutGlobalScopes()->sole();
    $this->actingAs($this->owner)->delete(route('workspace.transactions.destroy', [$this->ws, $tx]));
    expect($entry->fresh()->status)->toBe(PlanEntry::EXPECTED);
});

it('confirms the planned amount in one tap and can cancel expected income', function () {
    $salary = makeIncomeSource($this->ws);
    $entry = planLine($this->ws, $salary, '2027-03', '2500');

    $this->actingAs($this->owner)->post(route('workspace.income.receive', [$this->ws, $entry]))->assertSessionHasNoErrors();
    expect(Transaction::query()->withoutGlobalScopes()->sole()->amount)->toBe('2500.00');

    $april = planLine($this->ws, $salary, '2027-04', '2500');
    $this->actingAs($this->owner)->post(route('workspace.income.cancel', [$this->ws, $april]));
    expect(engineFor($this->ws, '2027-03-15')->month('2027-04')->stillExpectedIncome)->toBe('0.00');
});

it('searches and filters transactions', function () {
    $transport = makeCategory($this->ws, 'Transport');
    spend($this->ws, $this->groceries, '12.00', '2027-03-01', null, ['description' => 'Weekly basket', 'merchant' => 'Corner Market']);
    spend($this->ws, $transport, '250.00', '2027-02-10', null, ['description' => 'Bus pass']);

    $this->actingAs($this->owner)->get(route('workspace.transactions', [$this->ws, 'q' => 'basket']))->assertSee('Weekly basket')->assertDontSee('Bus pass');
    $this->actingAs($this->owner)->get(route('workspace.transactions', [$this->ws, 'q' => 'corner']))->assertSee('Weekly basket');
    $this->actingAs($this->owner)->get(route('workspace.transactions', [$this->ws, 'category' => $transport->public_id]))->assertSee('Bus pass')->assertDontSee('Weekly basket');
    $this->actingAs($this->owner)->get(route('workspace.transactions', [$this->ws, 'min' => '100']))->assertSee('Bus pass')->assertDontSee('Weekly basket');
    $this->actingAs($this->owner)->get(route('workspace.transactions', [$this->ws, 'from' => '2027-03-01', 'to' => '2027-03-31']))->assertSee('Weekly basket')->assertDontSee('Bus pass');
});

it('encrypts transaction notes at rest', function () {
    $this->actingAs($this->owner)->post(route('workspace.transactions.store', $this->ws), txPayload(['category' => $this->groceries->public_id, 'notes' => 'Private note']));
    expect(DB::table('transactions')->value('notes'))->not->toContain('Private note');
    expect(Transaction::query()->withoutGlobalScopes()->sole()->notes)->toBe('Private note');
});

it('quick add (Livewire) saves an expense with an undo toast', function () {
    $this->actingAs($this->owner);

    Livewire::test(QuickAdd::class, ['workspace' => $this->ws])
        ->set('amount', '12+8+30')
        ->assertSeeHtml('data-testid="qa-preview"') // finding 17: computed live in the browser
        ->set('category', $this->groceries->public_id)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(Transaction::query()->withoutGlobalScopes()->sole()->amount)->toBe('50.00')
        ->and(session('toast'))->toBe(__('ledger.expense_added'))
        ->and(session('undo_url'))->not->toBeNull();
});

it('quick add suggests a category from merchant memory', function () {
    $rule = new MerchantRule(['merchant_key' => 'corner market', 'category_id' => $this->groceries->id, 'hits' => 3]);
    $rule->workspace_id = $this->ws->id;
    $rule->save();
    $this->actingAs($this->owner);

    Livewire::test(QuickAdd::class, ['workspace' => $this->ws])
        ->set('merchant', 'Corner Market')
        ->assertSet('category', $this->groceries->public_id)
        ->assertSet('suggestedName', 'Groceries');
});

it('quick add refuses a user who is not a member', function () {
    $stranger = User::factory()->create();
    $this->actingAs($stranger);

    Livewire::test(QuickAdd::class, ['workspace' => $this->ws])->assertStatus(404);
});

it('quick add rejects a forged workspace id', function () {
    $this->actingAs($this->owner);
    $other = workspaceFor(User::factory()->create());

    Livewire::test(QuickAdd::class, ['workspace' => $this->ws])
        ->set('workspaceId', $other->public_id);
})->throws(CannotUpdateLockedPropertyException::class);

it('renders the transactions page and the quick add sheet', function () {
    spend($this->ws, $this->groceries, '12.00', '2027-03-01', null, ['description' => 'Weekly basket']);

    $this->actingAs($this->owner)->get(route('workspace.transactions', $this->ws))
        ->assertOk()->assertSee('Weekly basket')->assertSee('data-testid="quick-add-button"', false)->assertSeeLivewire('quick-add');
});
