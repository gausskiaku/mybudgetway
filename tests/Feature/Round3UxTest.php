<?php

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Livewire\QuickAdd;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Platform\Settings;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Services\WorkspaceService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Verified;
use Livewire\Livewire;

/*
| Round 3, findings 15, 17-22, 26, 28-32. Invented data only.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00:00'));
    $this->owner = User::factory()->create(['name' => 'Ines', 'locale' => 'en']);
    $this->ws = workspaceFor($this->owner, ['name' => 'Okafor family', 'start_month' => '2026-11-01']);
});

it('finding 15: quick-add categories have a readable name; the honeypot is hidden from screen readers', function () {
    $food = makeCategory($this->ws, 'Groceries');
    $this->actingAs($this->owner);
    app(CurrentWorkspace::class)->set($this->ws);
    Livewire::test(QuickAdd::class, ['workspace' => $this->ws])
        ->assertSeeHtml('aria-label="Groceries"')->assertDontSeeHtml('aria-label="'.$food->public_id.'"');

    auth()->logout();
    $html = $this->get('/register')->getContent();
    preg_match('/<div class="hidden" aria-hidden="true" data-testid="honeypot">.*?<\/div>/s', $html, $m);
    expect($m)->not->toBeEmpty()
        ->and($m[0])->toContain('tabindex="-1"')->toContain('autocomplete="off"')->toContain('aria-hidden="true"');
});

it('finding 17: the quick-add total is computed live and replaced by an error when the input is invalid', function () {
    makeCategory($this->ws, 'Groceries');
    $this->actingAs($this->owner);
    app(CurrentWorkspace::class)->set($this->ws);
    $html = Livewire::test(QuickAdd::class, ['workspace' => $this->ws])->set('amount', '300+30,5+')->html();

    expect($html)->toContain('x-show="preview && ! invalid"')->toContain('data-testid="qa-invalid"')
        ->not->toContain('330,50')->not->toContain('330.50');
});

it('finding 18/19: the annual view hides months before the start, opens on this month, saves only when changed', function () {
    $this->actingAs($this->owner);
    $html = $this->get(route('workspace.planning', [$this->ws, 'view' => 'annual', 'year' => 2026]))->assertOk()->getContent();

    expect($html)->toContain('data-current-month')
        ->toContain('x-show="dirty > 0"')                          // save bar only with changes
        ->toContain('data-testid="annual-save-bar"')
        ->not->toContain(__('planning.copy_year_title'));               // 2025 is before the start

    // October 2026 is before the start (November): no "copy October" offer, and the server refuses it.
    $this->get(route('workspace.planning', [$this->ws, 'month' => '2026-11']))->assertDontSee('data-testid="copy-previous"', false);
    $this->get(route('workspace.planning', [$this->ws, 'month' => '2026-12']))->assertSee('data-testid="copy-previous"', false);
    $this->post(route('workspace.planning.copy-month', $this->ws), ['from' => '2026-10', 'to' => '2026-11'])->assertSessionHasErrors('month');
});

it('finding 20: the "balance turns negative" banner keeps the minus sign', function () {
    $rent = makeCategory($this->ws, 'Rent');
    planLine($this->ws, $rent, '2027-01', '2106.90');

    $this->actingAs($this->owner)->get(route('workspace.dashboard', $this->ws))
        ->assertSee('(−CA$2,106.90)', false);
});

it('finding 21: choosing a template names the scenario', function () {
    $this->actingAs($this->owner)->get(route('workspace.whatif', $this->ws))->assertSee("x-init=\"\$watch('template'", false);
    $this->post(route('workspace.whatif.store', $this->ws), ['name' => '', 'template' => 'raise', 'start_month' => '2027-01', 'horizon_months' => 12])->assertRedirect();
    expect(Scenario::sole()->name)->toBe(__('scenarios.templates.raise'));
});

it('finding 22/32: the invitation says who invites, prefills the email, and lets the acceptor open the space', function () {
    [$invitation, $token] = app(WorkspaceService::class)->invite($this->ws, $this->owner, 'tom@example.test', 'member');

    $this->get(route('invitations.show', ['token' => $token]))
        ->assertSee('Ines invites you to join “Okafor family”', false)
        ->assertSee(route('register'), false)->assertDontSee('?email=', false); // round 4 H: no email in URLs
    $this->get(route('register'))->assertSee('value="tom@example.test"', false); // prefilled from the session

    $tom = User::factory()->create(['email' => 'tom@example.test']);
    $this->actingAs($tom)->get(route('invitations.show', ['token' => $token]))
        ->assertDontSee(__('workspaces.invitations.page_text', ['email' => 'tom@example.test']))
        ->assertSee(__('workspaces.invitations.page_text_auth', ['email' => 'tom@example.test', 'current' => 'tom@example.test']));
    $this->actingAs($tom)->post(route('invitations.accept', ['token' => $token]))->assertRedirect();

    // Finding 32: already accepted, by this person → "Open the space".
    $this->actingAs($tom)->get(route('invitations.show', ['token' => $token]))
        ->assertSee('data-testid="open-workspace"', false)->assertDontSee(__('workspaces.invitations.ask_new'));
});

it('finding 26: a member without plan rights sees a read-only explanation', function () {
    $this->ws->update(['members_can_edit_plan' => false]);
    $member = addMember($this->ws, 'member');

    $this->actingAs($member)->get(route('workspace.planning', $this->ws))->assertSee('data-testid="plan-readonly"', false)->assertSee(__('planning.readonly_notice'));
    $this->actingAs($this->owner)->get(route('workspace.planning', $this->ws))->assertDontSee('data-testid="plan-readonly"', false);
});

it('finding 28: closing the current month early asks for confirmation', function () {
    $this->actingAs($this->owner)->get(route('workspace.planning', [$this->ws, 'month' => '2026-11']))->assertSee('data-testid="close-early-warning"', false);
    $this->post(route('workspace.planning.close', $this->ws), ['month' => '2026-11'])->assertSessionHasErrors('month');
    expect(MonthClosure::count())->toBe(0);
    $this->post(route('workspace.planning.close', $this->ws), ['month' => '2026-11', 'confirm_early' => '1'])->assertSessionHasNoErrors();
    expect(MonthClosure::count())->toBe(1);
});

it('finding 28: a transaction in a closed month warns, then reopens or marks the month for review', function () {
    $food = makeCategory($this->ws, 'Groceries');
    $this->actingAs($this->owner)->post(route('workspace.planning.close', $this->ws), ['month' => '2026-11', 'confirm_early' => '1']);
    $tx = ['type' => 'expense', 'amount' => '42', 'occurred_on' => '2026-11-20', 'category' => $food->public_id, 'member' => 'shared'];

    $this->post(route('workspace.transactions.store', $this->ws), $tx)->assertSessionHasErrors('closed_month');
    expect(Transaction::count())->toBe(0);

    $this->post(route('workspace.transactions.store', $this->ws), $tx + ['closed_month' => 'review'])->assertSessionHasNoErrors();
    expect(Transaction::count())->toBe(1)->and(MonthClosure::sole()->needs_review)->toBeTrue();
    $this->get(route('workspace.planning', [$this->ws, 'month' => '2026-11']))->assertSee('data-testid="needs-review"', false);

    $this->post(route('workspace.transactions.store', $this->ws), $tx + ['closed_month' => 'reopen'])->assertSessionHasNoErrors();
    expect(MonthClosure::count())->toBe(0)->and(Transaction::count())->toBe(2);

    // Quick add too.
    $this->post(route('workspace.planning.close', $this->ws), ['month' => '2026-11', 'confirm_early' => '1']);
    app(CurrentWorkspace::class)->set($this->ws);
    Livewire::test(QuickAdd::class, ['workspace' => $this->ws])
        ->set('amount', '10')->set('category', $food->public_id)->set('occurred_on', '2026-11-21')
        ->call('save')->assertHasErrors('closed_month')
        ->set('closedMonth', 'review')->call('save')->assertHasNoErrors();
});

it('finding 29: account deletion confirms on the home page, and the blocking message links to the transfer', function () {
    $other = addMember($this->ws, 'member');
    $this->actingAs($this->owner)->delete(route('account.destroy'), ['password' => 'password-123', 'confirm' => '1'])
        ->assertSessionHas('transfer_links');
    $this->get(route('settings'))->assertSee('data-testid="transfer-links"', false)->assertSee(route('workspace.members', $this->ws), false);

    $solo = User::factory()->create(['locale' => 'en']);
    workspaceFor($solo);
    $this->actingAs($solo)->delete(route('account.destroy'), ['password' => 'password-123', 'confirm' => '1'])->assertRedirect(route('home'));
    $this->get(route('home'))->assertSee('data-testid="public-status"', false)->assertSee(__('account.deleted'));
});

it('finding 30: a platform admin lands on the administration, without an automatic budget', function () {
    $admin = User::factory()->platformAdmin()->create();
    event(new Verified($admin));
    expect(Workspace::query()->where('owner_id', $admin->id)->count())->toBe(0);

    $this->actingAs($admin)->get(route('app'))->assertRedirect(route('admin.dashboard'));
    $this->actingAs($admin)->get(route('app', ['space' => 1]))->assertRedirect(route('workspaces.create'));
    expect(Workspace::query()->where('owner_id', $admin->id)->count())->toBe(0);
});

it('finding 31: the suspension message shows the support address', function () {
    app(Settings::class)->set('brand.support_email', 'help@okafor.test');
    $user = User::factory()->create(['email' => 'blocked@example.test', 'suspended_at' => now()]);

    $this->post('/login', ['email' => 'blocked@example.test', 'password' => 'password-123'])->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain('help@okafor.test');

    app(Settings::class)->set('brand.support_email', '');
    $this->post('/login', ['email' => 'blocked@example.test', 'password' => 'password-123']);
    expect(session('errors')->first('email'))->toBe(__('auth.suspended_no_email'));
});
