<?php

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
    $this->alex = User::factory()->create(['name' => 'Alex']);
    $this->sam = User::factory()->create(['name' => 'Sam', 'locale' => 'en']);
    $this->household = workspaceFor($this->alex, ['name' => 'Home', 'start_month' => '2027-01-01']);
    addMember($this->household, 'member', $this->sam);
    $this->samPersonal = workspaceFor($this->sam, ['name' => 'Sam personal', 'type' => 'personal', 'start_month' => '2027-01-01']);
    $this->allowanceCat = makeCategory($this->household, 'Personal allowance', ['icon' => 'wallet']);

    $this->actingAs($this->alex)->post(route('workspace.allowances.store', $this->household), [
        'member' => $this->sam->public_id, 'category' => $this->allowanceCat->public_id,
    ])->assertSessionHasNoErrors();
    $this->link = AllowanceLink::query()->sole();
    // Consent: Sam accepts the proposal from their own account.
    $this->actingAs($this->sam)->post(route('allowance-requests.accept', $this->link->public_id), ['personal' => $this->samPersonal->public_id])->assertSessionHasNoErrors();
    $this->link->refresh();
});

it('creates an income source in the member\'s own personal space', function () {
    $source = IncomeSource::query()->withoutGlobalScopes()->find($this->link->income_source_id);

    expect($this->link->personal_workspace_id)->toBe($this->samPersonal->id)
        ->and($source->workspace_id)->toBe($this->samPersonal->id)
        ->and($source->name)->toBe('Allowance (Home)')
        ->and($source->member_id)->toBe($this->sam->id);
});

it('mirrors the planned allowance as planned income, both ways', function () {
    $this->actingAs($this->alex)->put(route('workspace.allowances.plan', [$this->household, $this->link->public_id]), [
        'month' => '2027-03', 'amount' => '300', 'scope' => 'forward',
    ])->assertSessionHasNoErrors();

    $h = engineFor($this->household, '2027-03-10', '2027-12');
    $p = engineFor($this->samPersonal, '2027-03-10', '2027-12');
    expect($h->month('2027-06')->categories[(string) $this->allowanceCat->id]->planned)->toBe('300.00')
        ->and($p->month('2027-06')->plannedIncome)->toBe('300.00')
        ->and($p->month('2027-02')->plannedIncome)->toBe('0.00');

    // Sam changes the planned income in their personal space: the household follows.
    $source = IncomeSource::query()->withoutGlobalScopes()->find($this->link->income_source_id);
    $this->actingAs($this->sam)->put(route('workspace.planning.line', $this->samPersonal), [
        'target_type' => 'income_source', 'target' => $source->public_id, 'month' => '2027-06', 'amount' => '350', 'scope' => 'month',
    ])->assertSessionHasNoErrors();

    expect(engineFor($this->household, '2027-03-10', '2027-12')->month('2027-06')->categories[(string) $this->allowanceCat->id]->planned)->toBe('350.00');
});

it('mirrors the payment as received income, and edits and deletions both ways', function () {
    $this->actingAs($this->alex)->post(route('workspace.transactions.store', $this->household), [
        'type' => 'expense', 'amount' => '150', 'occurred_on' => '2027-03-05', 'category' => $this->allowanceCat->public_id, 'member' => $this->sam->public_id,
    ])->assertSessionHasNoErrors();

    $paid = Transaction::query()->withoutGlobalScopes()->where('workspace_id', $this->household->id)->sole();
    $mirror = Transaction::query()->withoutGlobalScopes()->where('workspace_id', $this->samPersonal->id)->sole();
    expect($mirror->type)->toBe('income')->and($mirror->amount)->toBe('150.00')
        ->and($mirror->linked_transaction_id)->toBe($paid->id)
        ->and(engineFor($this->samPersonal, '2027-03-10')->month('2027-03')->actualIncome)->toBe('150.00');

    // Household side edited → personal follows.
    $this->actingAs($this->alex)->put(route('workspace.transactions.update', [$this->household, $paid]), [
        'type' => 'expense', 'amount' => '175', 'occurred_on' => '2027-03-05', 'category' => $this->allowanceCat->public_id, 'member' => $this->sam->public_id,
    ])->assertSessionHasNoErrors();
    expect($mirror->fresh()->amount)->toBe('175.00');

    // Personal side edited → household follows (the mirror was created for Sam, so Sam can edit it).
    $mirror->forceFill(['created_by' => $this->sam->id])->saveQuietly();
    $this->actingAs($this->sam)->put(route('workspace.transactions.update', [$this->samPersonal, $mirror]), [
        'type' => 'income', 'amount' => '180', 'occurred_on' => '2027-03-06', 'member' => $this->sam->public_id,
    ])->assertSessionHasNoErrors()->assertRedirect();
    expect($paid->fresh()->amount)->toBe('180.00');

    // Deleting one side deletes the other; undo restores both.
    $this->actingAs($this->alex)->delete(route('workspace.transactions.destroy', [$this->household, $paid]));
    expect(Transaction::query()->withoutGlobalScope('workspace')->where('workspace_id', $this->samPersonal->id)->count())->toBe(0);
    $this->actingAs($this->alex)->post(route('workspace.transactions.restore', [$this->household, $paid]));
    expect(Transaction::query()->withoutGlobalScope('workspace')->where('workspace_id', $this->samPersonal->id)->count())->toBe(1);
});

it('does not mirror other members, other categories or shared payments', function () {
    $food = makeCategory($this->household, 'Food');
    spend($this->household, $this->allowanceCat, '50', '2027-03-02', $this->alex);  // Alex, not linked
    spend($this->household, $food, '60', '2027-03-02', $this->sam);                  // other category
    spend($this->household, $this->allowanceCat, '70', '2027-03-02');               // shared

    expect(Transaction::query()->withoutGlobalScope('workspace')->where('workspace_id', $this->samPersonal->id)->count())->toBe(0);
});

it('keeps the mirror private to the member', function () {
    $this->actingAs($this->sam)->get(route('workspace.planning', $this->samPersonal))->assertOk()->assertSee('Allowance (Home)');

    // Alex (household owner) cannot open Sam's personal space.
    $this->actingAs($this->alex)->get(route('workspace.planning', $this->samPersonal))->assertNotFound();
    $this->actingAs($this->alex)->get(route('workspace.transactions', $this->samPersonal))->assertNotFound();

    // A third member of the household sees only the household line.
    $third = addMember($this->household, 'member');
    $this->actingAs($third)->get(route('workspace.allowances', $this->household))->assertOk()->assertSee('Sam');
    $this->actingAs($third)->get(route('workspace.dashboard', $this->samPersonal))->assertNotFound();
});

it('only links members to an expense category of the shared space', function () {
    $stranger = User::factory()->create();
    $this->actingAs($this->alex)->post(route('workspace.allowances.store', $this->household), [
        'member' => $stranger->public_id, 'category' => $this->allowanceCat->public_id,
    ])->assertNotFound();

    $foreignCat = app(CurrentWorkspace::class)->runAs(null, fn () => makeCategory(workspaceFor(User::factory()->create()), 'Foreign'));
    $this->actingAs($this->alex)->post(route('workspace.allowances.store', $this->household), [
        'member' => $this->sam->public_id, 'category' => $foreignCat->public_id,
    ])->assertNotFound();

    $member = addMember($this->household, 'member');
    $this->household->update(['members_can_edit_plan' => false]);
    $this->actingAs($member)->post(route('workspace.allowances.store', $this->household), [
        'member' => $this->sam->public_id, 'category' => $this->allowanceCat->public_id,
    ])->assertForbidden();
});

it('stops syncing after unlinking, keeping existing amounts', function () {
    spend($this->household, $this->allowanceCat, '40', '2027-03-02', $this->sam);
    $this->actingAs($this->alex)->delete(route('workspace.allowances.destroy', [$this->household, $this->link->public_id]))->assertSessionHasNoErrors();

    spend($this->household, $this->allowanceCat, '25', '2027-03-03', $this->sam);
    expect(Transaction::query()->withoutGlobalScope('workspace')->where('workspace_id', $this->samPersonal->id)->count())->toBe(1)
        ->and(AllowanceLink::count())->toBe(0);
});
