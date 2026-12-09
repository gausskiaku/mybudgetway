<?php

use App\Modules\Household\Models\MonthSettlement;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Offline\OfflineOwner;
use App\Modules\Offline\Services\SnapshotBuilder;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/*
| Offline mode: the copy of figures kept on the device (snapshot), and the
| entries typed without a connection, sent later exactly once (sync).
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 09:00'));
    $this->owner = User::factory()->create(['name' => 'Ines', 'locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['name' => 'Foyer', 'start_month' => '2027-01-01']);
    $this->partner = addMember($this->ws, WorkspaceMember::MEMBER, User::factory()->create(['name' => 'Noah', 'locale' => 'en']));
    app(CurrentWorkspace::class)->set($this->ws);
    $this->food = makeCategory($this->ws, 'Groceries');
    $this->salary = makeCategory($this->ws, 'Bonus', ['kind' => 'income']);
    $this->sync = fn (array $data = [], ?User $as = null) => $this->actingAs($as ?? $this->owner)
        ->postJson(route('workspace.offline.sync', $this->ws), $data + [
            'client_id' => $data['client_id'] ?? (string) Str::uuid(),
            'type' => 'expense',
            'amount' => '42.50',
            'occurred_on' => '2027-03-09',
            'category' => $this->food->public_id,
            'member' => 'shared',
        ]);
});

// ---- Sending entries made offline -------------------------------------------

it('saves an expense made offline', function () {
    $id = (string) Str::uuid();
    ($this->sync)(['client_id' => $id, 'description' => 'Market', 'paid_by' => $this->partner->public_id])
        ->assertCreated()->assertJson(['status' => 'created', 'review' => false]);

    $tx = Transaction::query()->sole();
    expect($tx->amount)->toBe('42.50')
        ->and($tx->client_uuid)->toBe($id)
        ->and($tx->category_id)->toBe($this->food->id)
        ->and($tx->created_by)->toBe($this->owner->id)
        ->and($tx->description)->toBe('Market')
        ->and($tx->occurred_on->toDateString())->toBe('2027-03-09');
});

it('never creates the same entry twice (retries, two tabs, a lost answer)', function () {
    $id = (string) Str::uuid();
    ($this->sync)(['client_id' => $id])->assertCreated();
    ($this->sync)(['client_id' => $id])->assertOk()->assertJson(['status' => 'duplicate']);
    ($this->sync)(['client_id' => strtoupper($id)])->assertOk()->assertJson(['status' => 'duplicate']);
    ($this->sync)(['client_id' => $id, 'amount' => '99'])->assertOk()->assertJson(['status' => 'duplicate']);

    expect(Transaction::query()->count())->toBe(1)
        ->and(Transaction::query()->sole()->amount)->toBe('42.50');
});

it('does not bring back an entry deleted after it was sent', function () {
    $id = (string) Str::uuid();
    ($this->sync)(['client_id' => $id])->assertCreated();
    Transaction::query()->sole()->delete();

    ($this->sync)(['client_id' => $id])->assertOk()->assertJson(['status' => 'deleted']);
    expect(Transaction::query()->count())->toBe(0)->and(Transaction::withTrashed()->count())->toBe(1);
});

it('refuses an id already used by another member', function () {
    $id = (string) Str::uuid();
    ($this->sync)(['client_id' => $id])->assertCreated();
    ($this->sync)(['client_id' => $id], $this->partner)->assertStatus(409)->assertJson(['status' => 'conflict']);
    expect(Transaction::query()->count())->toBe(1);
});

it('keeps the same id usable in two different spaces', function () {
    $id = (string) Str::uuid();
    ($this->sync)(['client_id' => $id])->assertCreated();

    $mine = workspaceFor($this->owner, ['type' => 'personal', 'start_month' => '2027-01-01']);
    app(CurrentWorkspace::class)->set($mine);
    $cat = makeCategory($mine, 'Food');
    $this->actingAs($this->owner)->postJson(route('workspace.offline.sync', $mine), [
        'client_id' => $id, 'type' => 'expense', 'amount' => '5', 'occurred_on' => '2027-03-09', 'category' => $cat->public_id,
    ])->assertCreated();

    expect(Transaction::withoutGlobalScopes()->where('client_uuid', $id)->count())->toBe(2);
});

it('saves an income made offline, without "paid by"', function () {
    ($this->sync)(['type' => 'income', 'category' => $this->salary->public_id, 'amount' => '100', 'paid_by' => $this->partner->public_id])->assertCreated();
    $tx = Transaction::query()->sole();
    expect($tx->type)->toBe('income')->and($tx->paid_by)->toBeNull();
});

it('asks for a correction when the entry cannot be saved as typed', function () {
    ($this->sync)(['client_id' => 'not-a-uuid'])->assertStatus(422)->assertJsonValidationErrors('client_id');
    ($this->sync)(['amount' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('amount');
    ($this->sync)(['category' => null])->assertStatus(422)->assertJsonValidationErrors('category');
    ($this->sync)(['type' => 'savings'])->assertStatus(422)->assertJsonValidationErrors('type');
    ($this->sync)(['occurred_on' => '2026-06-01'])->assertStatus(422)->assertJsonValidationErrors('occurred_on');
    // A category deleted while the expense waited on the device.
    $gone = makeCategory($this->ws, 'Old');
    $public = $gone->public_id;
    $gone->forceDelete();
    ($this->sync)(['category' => $public])->assertStatus(422)->assertJsonValidationErrors('category');
    // A member who left the space meanwhile.
    ($this->sync)(['member' => (string) Str::ulid()])->assertStatus(422)->assertJsonValidationErrors('member');

    expect(Transaction::query()->count())->toBe(0);
});

it('saves into a month closed meanwhile and marks it to review', function () {
    $closure = new MonthClosure(['month' => '2027-02-01', 'closed_at' => now()]);
    $closure->workspace_id = $this->ws->id;
    $closure->save();

    ($this->sync)(['occurred_on' => '2027-02-20'])->assertCreated()->assertJson(['review' => true, 'month' => 'February 2027']);

    expect(Transaction::query()->count())->toBe(1)
        ->and(MonthClosure::query()->sole()->needs_review)->toBeTrue();
});

it('refuses a month settled between members: the date must change', function () {
    MonthSettlement::query()->withoutGlobalScopes()->forceCreate([
        'public_id' => (string) Str::ulid(), 'workspace_id' => $this->ws->id, 'month' => '2027-02-01',
        'cash_before' => 0, 'withdrawals' => 0, 'surplus' => 0, 'cash_after' => 0, 'deficit_after' => 0,
        'snapshot' => [], 'closed_at' => now(),
    ]);

    ($this->sync)(['occurred_on' => '2027-02-20'])->assertStatus(422)->assertJsonValidationErrors('occurred_on');
    expect(Transaction::query()->count())->toBe(0);
});

it('rejects people outside the space, logged out or unverified', function () {
    $stranger = User::factory()->create();
    ($this->sync)([], $stranger)->assertNotFound();

    $this->app['auth']->forgetGuards();
    $this->postJson(route('workspace.offline.sync', $this->ws), ['client_id' => (string) Str::uuid()])->assertUnauthorized();

    $unverified = addMember($this->ws, WorkspaceMember::MEMBER, User::factory()->unverified()->create());
    ($this->sync)([], $unverified)->assertForbidden();

    expect(Transaction::query()->count())->toBe(0);
});

it('lets a member who was removed from a couple see the refusal', function () {
    WorkspaceMember::query()->where('user_id', $this->partner->id)->delete();
    ($this->sync)([], $this->partner)->assertNotFound();
});

it('still sends what waits when the admin switches the offline mode off', function () {
    settings()->set('features.offline', false);
    ($this->sync)()->assertCreated();
    $this->actingAs($this->owner)->getJson(route('workspace.offline.snapshot', $this->ws))->assertNotFound();
});

// ---- The copy of figures ---------------------------------------------------------

it('gives the figures of the month, formatted, and what the offline form needs', function () {
    planLine($this->ws, $this->food, '2027-03', '400');
    spend($this->ws, $this->food, '120', '2027-03-05');

    $json = $this->actingAs($this->owner)->getJson(route('workspace.offline.snapshot', $this->ws))
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();

    expect($json['v'])->toBe(SnapshotBuilder::VERSION)
        ->and($json['workspace'])->toMatchArray(['id' => $this->ws->public_id, 'name' => 'Foyer', 'currency' => 'CAD'])
        ->and($json['month']['key'])->toBe('2027-03')
        ->and($json['figures'])->toHaveCount(8)
        ->and($json['categories'][0])->toMatchArray(['label' => 'Groceries', 'pct' => 30, 'status' => 'normal'])
        ->and($json['categories'][0]['actual'])->toContain('120.00')
        ->and($json['recent'][0])->toMatchArray(['label' => 'Groceries', 'type' => 'expense'])
        ->and(collect($json['form']['expense'])->pluck('name')->all())->toContain('Groceries')
        ->and(collect($json['form']['income'])->pluck('name')->all())->toBe(['Bonus'])
        ->and(collect($json['form']['members'])->pluck('id')->all())->toContain($this->owner->public_id, $this->partner->public_id)
        ->and($json['form']['shared'])->toBeTrue()
        ->and($json['form']['start'])->toBe('2027-01-01');
});

it('keeps the copy to the minimum: no notes, merchants, descriptions or internal ids', function () {
    spend($this->ws, $this->food, '15', '2027-03-05', null, ['notes' => 'secret note', 'merchant' => 'Corner shop', 'description' => 'Private text']);

    $body = $this->actingAs($this->owner)->get(route('workspace.offline.snapshot', $this->ws))->assertOk()->getContent();

    expect($body)->not->toContain('secret note')->not->toContain('Corner shop')->not->toContain('Private text')
        ->not->toContain('"workspace_id"')->not->toContain('"user_id"')->not->toContain('email');
});

it('shows each space only to its members', function () {
    $other = workspaceFor(User::factory()->create(), ['name' => 'Elsewhere']);
    $this->actingAs($this->owner)->getJson(route('workspace.offline.snapshot', $other))->assertNotFound();
});

// ---- What pages tell the device ----------------------------------------------------

it('tells the device whose copy it keeps, without the id or the email', function () {
    $html = $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertOk()->getContent();

    $owner = OfflineOwner::of($this->owner);
    expect($html)->toContain('name="mbw-offline" content="user"')
        ->toContain('data-owner="'.$owner.'"')
        ->toContain('data-ws="'.$this->ws->public_id.'"')
        ->toContain('id="mbw-offline-text"')
        ->not->toContain('data-owner="'.$this->owner->public_id.'"');
    expect($owner)->not->toBe(OfflineOwner::of($this->partner))->toHaveLength(40);
});

it('tells the device to lock its copy on logged-out pages, and to erase figures when switched off', function () {
    $this->get('/login')->assertSee('name="mbw-offline" content="guest"', false);
    $this->get('/offline')->assertSee('name="mbw-offline" content="page"', false)->assertSee('data-testid="offline-page"', false);

    settings()->set('features.offline', false);
    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))
        ->assertSee('name="mbw-offline" content="off"', false)->assertDontSee('data-snapshot=', false);
});

it('marks the Quick Add form so it can be kept offline', function () {
    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))->assertOk()
        ->assertSee('x-data="quickAddForm"', false)
        ->assertSee('data-ws="'.$this->ws->public_id.'"', false)
        ->assertSee('data-testid="offline-status"', false);
});
