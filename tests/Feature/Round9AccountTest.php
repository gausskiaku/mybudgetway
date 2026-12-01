<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\AccountDeletedNotification;
use App\Modules\Identity\Notifications\AccountRestoredNotification;
use App\Modules\Identity\Services\AccountService;
use App\Modules\Platform\Http\Controllers\InstallController;
use App\Modules\Platform\Mail\ContactMail;
use App\Modules\Platform\Mail\TestMail;
use App\Modules\Platform\Models\ContactMessage;
use App\Modules\Workspaces\Mail\WorkspaceInvitationMail;
use App\Modules\Workspaces\Models\Invitation;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Services\WorkspaceService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 10:00:00'));
    @unlink(InstallController::lockPath());
    $this->gone = function () {
        Notification::fake();
        $user = User::factory()->create(['email' => 'leaving@example.test', 'locale' => 'en']);
        $this->personal = workspaceFor($user, ['name' => 'Mine']);
        $this->other = User::factory()->create();
        $this->household = workspaceFor($this->other, ['name' => 'Ours']);
        addMember($this->household, 'admin', $user);
        $this->actingAs($user)->delete(route('account.destroy'), ['password' => 'password-123', 'confirm' => '1'])->assertRedirect(route('home'));
        $this->flushSession();

        return $user->fresh();
    };
    $this->login = fn (string $password = 'password-123') => $this->post('/login', ['email' => 'leaving@example.test', 'password' => $password]);
});

afterEach(fn () => @unlink(InstallController::lockPath()));

// ---- Deletion and restoration -------------------------------------------------

it('disables a deleted account at once and says until when it can be restored', function () {
    $user = ($this->gone)();
    expect($user->isPendingDeletion())->toBeTrue()
        ->and($user->isMemberOf($this->household))->toBeFalse()
        ->and(Workspace::query()->whereKey($this->personal->id)->exists())->toBeFalse();
    $this->assertGuest();
    Notification::assertSentTo($user, AccountDeletedNotification::class, function ($n) use ($user) {
        $mail = $n->toMail($user);

        return str_contains($mail->subject, 'Apr 9, 2027') && str_contains($mail->actionUrl, '/account/restore/'.$user->public_id) && str_contains($mail->actionUrl, 'signature=');
    });
});

it('restores the account from the login page, with its spaces and roles, without logging in', function () {
    $user = ($this->gone)();
    ($this->login)('wrong-password')->assertSessionHasErrors('email');
    $this->get(route('account.restore'))->assertRedirect(route('login'));

    ($this->login)()->assertRedirect(route('account.restore'));
    $this->assertGuest();
    $this->get(route('account.restore'))->assertOk()->assertSee('leaving@example.test');
    $this->post(route('account.restore.store'))->assertRedirect(route('login'))->assertSessionHas('status', __('account.restore.done', [], 'en'));
    $this->assertGuest();

    $user->refresh();
    expect($user->isPendingDeletion())->toBeFalse()->and($user->deletion_snapshot)->toBeNull()
        ->and(Workspace::query()->whereKey($this->personal->id)->exists())->toBeTrue()
        ->and($user->roleIn($this->personal))->toBe('owner')
        ->and($user->roleIn($this->household))->toBe('admin');
    Notification::assertSentTo($user, AccountRestoredNotification::class);
    ($this->login)();
    $this->assertAuthenticatedAs($user);
});

it('restores from the link of the email, and refuses a forged one', function () {
    $user = ($this->gone)();
    $url = app(AccountService::class)->restoreUrl($user);
    $this->get($url.'x')->assertForbidden();
    $this->get('/account/restore/'.$user->public_id)->assertForbidden();
    $this->get($url)->assertRedirect(route('account.restore'));
    $this->post(route('account.restore.store'))->assertRedirect(route('login'));
    expect($user->fresh()->isPendingDeletion())->toBeFalse();
    $this->get($url)->assertRedirect(route('login')); // nothing left to restore
});

it('cannot be restored without the password or the link', function () {
    $user = ($this->gone)();
    $this->post(route('account.restore.store'))->assertRedirect(route('login'));
    expect($user->fresh()->isPendingDeletion())->toBeTrue();

    // The right expires after 15 minutes.
    ($this->login)();
    $this->travel(16)->minutes();
    $this->post(route('account.restore.store'));
    expect($user->fresh()->isPendingDeletion())->toBeTrue();
});

it('erases everything for good after 30 days', function () {
    $user = ($this->gone)();
    $this->travel(29)->days();
    $this->artisan('mybudgetway:purge')->assertSuccessful();
    expect(User::query()->whereKey($user->id)->exists())->toBeTrue();
    $this->travel(2)->days();
    expect(app(AccountService::class)->restore($user->fresh()))->toBeFalse();
    $this->artisan('mybudgetway:purge')->assertSuccessful();
    // Shared history rests on what they paid: the row stays, with nothing personal.
    expect(User::query()->where('email', 'leaving@example.test')->exists())->toBeFalse()->and(User::query()->find($user->id)?->email ?? 'erased-')->toStartWith('erased-')
        ->and(Workspace::withTrashed()->whereKey($this->personal->id)->exists())->toBeFalse();
});

it('does not bring back a space deleted earlier, nor a shared space that is gone', function () {
    $user = User::factory()->create(['email' => 'leaving@example.test']);
    $old = workspaceFor($user, ['name' => 'Old']);
    app(WorkspaceService::class)->delete($old);
    $owner = User::factory()->create();
    $shared = workspaceFor($owner);
    addMember($shared, 'member', $user);
    app(AccountService::class)->delete($user);
    app(WorkspaceService::class)->delete($shared);
    expect(app(AccountService::class)->restore($user->fresh()))->toBeTrue()
        ->and(Workspace::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and($user->fresh()->workspaces()->count())->toBe(0);
});

it('ends every open session of a deleted account', function () {
    $user = User::factory()->create();
    workspaceFor($user);
    app(AccountService::class)->delete($user);
    $this->actingAs($user->fresh())->get(route('settings'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('tells a person registering again that their account can be restored', function () {
    ($this->gone)();
    $payload = registrationPayload(['email' => 'leaving@example.test']);
    $this->post('/register', $payload)->assertSessionHasErrors(['email' => __('account.restore.register', [], app()->getLocale())]);
});

it('lets an admin restore an account on request', function () {
    $user = ($this->gone)();
    $admin = User::factory()->platformAdmin()->create();
    $this->actingAs($admin)->get(route('admin.users.show', $user))->assertOk()->assertSee('data-testid="pending-deletion"', false);
    $this->get(route('admin.users'))->assertOk();
    $this->post(route('admin.users.restore', $user))->assertSessionHasNoErrors();
    expect($user->fresh()->isPendingDeletion())->toBeFalse();
    $this->post(route('admin.users.restore', $user))->assertSessionHasErrors('user');
    $this->get(route('admin.users.show', $user))->assertOk()->assertDontSee('admin.events.');
    $this->actingAs($this->other)->post(route('admin.users.restore', $user))->assertNotFound();
});

// ---- Invitations ----------------------------------------------------------------

it('shows my pending invitation on the overview and accepts it in one tap', function () {
    Mail::fake();
    $owner = User::factory()->create(['name' => 'Nadia']);
    $household = workspaceFor($owner, ['name' => 'Family']);
    $guest = User::factory()->create(['email' => 'guest@example.test', 'locale' => 'en']);
    $mine = workspaceFor($guest);
    app(WorkspaceService::class)->invite($household, $owner, 'guest@example.test', 'member');
    $inv = Invitation::query()->sole();

    $this->actingAs(User::factory()->create())->post(route('invitations.accept-mine', $inv->public_id))->assertNotFound();
    $this->actingAs($guest)->get(route('workspace.dashboard', $mine))->assertOk()->assertSee('data-testid="my-invitation"', false)->assertSee('Family');
    $this->post(route('invitations.accept-mine', $inv->public_id))->assertRedirect(route('workspace.dashboard', $household));
    expect($guest->isMemberOf($household))->toBeTrue();
    $this->get(route('workspace.dashboard', $mine))->assertDontSee('data-testid="my-invitation"', false);
});

it('never creates an account for the invited person', function () {
    Mail::fake();
    $owner = User::factory()->create();
    $ws = workspaceFor($owner);
    $this->actingAs($owner)->post(route('workspace.invitations.store', $ws), ['email' => 'new@example.test', 'role' => 'member'])->assertSessionHasNoErrors();
    expect(User::query()->where('email', 'new@example.test')->exists())->toBeFalse();
    $this->get(route('workspace.members', $ws))->assertOk()->assertSee('data-testid="invitation-help"', false);
});

it('never shows an expired invitation or one for an unverified address', function () {
    Mail::fake();
    $owner = User::factory()->create();
    app(WorkspaceService::class)->invite(workspaceFor($owner), $owner, 'guest@example.test', 'member');
    $guest = User::factory()->unverified()->create(['email' => 'guest@example.test']);
    expect(Invitation::query()->pendingFor($guest)->count())->toBe(0);
    $guest->forceFill(['email_verified_at' => now()])->save();
    expect(Invitation::query()->pendingFor($guest)->count())->toBe(1);
    $this->travel(8)->days();
    expect(Invitation::query()->pendingFor($guest)->count())->toBe(0);
});

// ---- Emails -----------------------------------------------------------------------

it('brands every email: logo, name, footer, support address', function () {
    config(['app.url' => 'https://budget.example.test']);
    settings()->set('brand.support_email', 'support@example.test');
    $owner = User::factory()->create();
    $ws = workspaceFor($owner);
    $inv = Invitation::create(['workspace_id' => $ws->id, 'email' => 'a@example.test', 'role' => 'member', 'token_hash' => Invitation::hashToken('x'), 'expires_at' => now()->addDays(7), 'invited_by' => $owner->id]);
    $contact = ContactMessage::query()->forceCreate(['name' => 'Ana', 'email' => 'ana@example.test', 'subject' => 'Hello', 'message' => "Line <b>one</b>\nLine two", 'locale' => 'en']);

    foreach ([new WorkspaceInvitationMail($inv, str_repeat('a', 64), $owner), new TestMail, new ContactMail($contact)] as $mail) {
        $html = $mail->render();
        expect($html)->toContain('https://budget.example.test/icons/icon-192.png')->toContain('MyBudgetWay')
            ->toContain('support@example.test')->toContain('budget.example.test')
            ->not->toContain('Laravel')->not->toContain('mail.footer');
    }
    expect((new ContactMail($contact))->render())->not->toContain('<b>one</b>')->toContain('Line two');
    expect((string) (new AccountRestoredNotification)->toMail($owner)->render())->toContain('icon-192.png')->not->toContain('Laravel');
});

it('answers to the contact form reach the person who wrote', function () {
    $contact = ContactMessage::query()->forceCreate(['name' => 'Ana', 'email' => 'ana@example.test', 'subject' => 'Hello', 'message' => 'Hi', 'locale' => 'en']);
    config(['mail.reply_to' => ['address' => 'support@example.test', 'name' => 'Support']]);
    Mail::forgetMailers();
    Mail::to('support@example.test')->send(new ContactMail($contact));
    $sent = Mail::mailer('array')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    expect(collect($sent->getReplyTo())->map->getAddress()->all())->toBe(['ana@example.test']);
});

it('checks the sender address in the admin and lets the footer be edited', function () {
    $admin = User::factory()->platformAdmin()->create();
    $this->actingAs($admin)->get(route('admin.settings.edit', 'mail'))->assertOk()->assertSee('data-testid="mail-check"', false);
    settings()->set('mail.footer_en', 'Custom footer text');
    app()->setLocale('en');
    expect((new TestMail)->render())->toContain('Custom footer text');
});

// ---- First administrator -------------------------------------------------------------

it('makes an existing account administrator with the installer, password required', function () {
    $token = str_repeat('Q7', 20);
    config(['app.install_token' => $token]);
    $user = User::factory()->create(['email' => 'me@example.test', 'password' => Hash::make('a-long-pass-2026')]);
    $post = fn (string $pw) => $this->post("/install/{$token}/admin", ['name' => 'Me', 'email' => 'me@example.test', 'password' => $pw, 'password_confirmation' => $pw]);
    $post('another-pass-2026')->assertSessionHasErrors('email');
    expect($user->fresh()->isPlatformAdmin())->toBeFalse();
    $post('a-long-pass-2026')->assertRedirect(route('login'));
    expect($user->fresh()->isPlatformAdmin())->toBeTrue()->and(Hash::check('a-long-pass-2026', $user->fresh()->password))->toBeTrue();
    $this->get("/install/{$token}")->assertNotFound();
});
