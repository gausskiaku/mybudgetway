<?php

use App\Modules\Identity\Models\User;
use App\Modules\Platform\Mail\TestMail;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Shared\Audit\SecurityLogger;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->admin = User::factory()->platformAdmin()->create(['locale' => 'en']);
    $this->target = User::factory()->create(['email' => 'target@example.test', 'locale' => 'en']);
    $this->actingAs($this->admin);
    $this->text = fn (string $key, ?string $fr, ?string $en) => $this->put(route('admin.texts.update'), ['key' => $key, 'fr' => $fr, 'en' => $en]);
});

it('rewrites any text of the app without code, and gives the original back', function () {
    ($this->text)('goals.new', 'Nouveau rêve', 'New dream')->assertSessionHasNoErrors();
    expect(__('goals.new', [], 'en'))->toBe('New dream')->and(__('goals.new', [], 'fr'))->toBe('Nouveau rêve');

    $ws = workspaceFor($this->target);
    $this->actingAs($this->target)->get(route('workspace.goals', $ws))->assertOk()->assertSee('New dream');

    $this->actingAs($this->admin);
    ($this->text)('goals.new', '', '');
    expect(__('goals.new', [], 'en'))->toBe('New goal');
});

it('applies to emails, placeholders and plurals', function () {
    ($this->text)('mail.footer', null, 'Our own footer')->assertSessionHasNoErrors();
    app()->setLocale('en');
    expect((new TestMail)->render())->toContain('Our own footer');

    ($this->text)('goals.progress_label', null, 'Already :pct done')->assertSessionHasNoErrors();
    expect(__('goals.progress_label', ['pct' => '40 %'], 'en'))->toBe('Already 40 % done');
    ($this->text)('goals.months', null, '{1} :count moon|[2,*] :count moons')->assertSessionHasNoErrors();
    expect(trans_choice('goals.months', 3, ['count' => 3], 'en'))->toBe('3 moons');
});

it('refuses unknown variables, broken plurals and unknown keys', function () {
    ($this->text)('goals.progress_label', null, 'Hello :unknown')->assertSessionHasErrors('en');
    ($this->text)('goals.months', null, 'only one form')->assertSessionHasErrors('en');
    ($this->text)('nope.nothing', null, 'x')->assertSessionHasErrors('key');
    ($this->text)('admin.title', null, 'x')->assertSessionHasErrors('key');
});

it('never lets a text inject HTML in a page', function () {
    ($this->text)('goals.new', null, '<script>alert(1)</script>');
    $ws = workspaceFor($this->target);
    $this->actingAs($this->target)->get(route('workspace.goals', $ws))->assertOk()->assertDontSee('<script>alert(1)</script>', false);
});

it('finds texts by word, by part, or only the changed ones', function () {
    $this->get(route('admin.texts', ['q' => 'New goal']))->assertOk()->assertSee('goals.new');
    $this->get(route('admin.texts', ['group' => 'mail']))->assertOk()->assertSee('mail.verify.subject')->assertDontSee('goals.new');
    ($this->text)('goals.new', null, 'New dream');
    $this->get(route('admin.texts', ['group' => 'changed']))->assertOk()->assertSee('goals.new')->assertDontSee('mail.verify.subject');
});

it('edits a user, closes sessions and removes a lost 2FA', function () {
    Notification::fake();
    $put = fn (array $d) => $this->put(route('admin.users.update', $this->target), $d + ['name' => 'New name', 'email' => 'target@example.test']);
    $put([])->assertSessionHasNoErrors();
    expect($this->target->fresh()->name)->toBe('New name')->and($this->target->fresh()->hasVerifiedEmail())->toBeTrue();
    $put(['email' => $this->admin->email])->assertSessionHasErrors('email');
    $put(['email' => 'New@example.test'])->assertSessionHasNoErrors();
    expect($this->target->fresh()->email)->toBe('new@example.test')->and($this->target->fresh()->hasVerifiedEmail())->toBeFalse();

    $this->target->forceFill(['two_factor_secret' => 'x', 'two_factor_confirmed_at' => now()])->save();
    $this->get(route('admin.users.show', $this->target))->assertOk()->assertSee('data-testid="edit-user"', false);
    $this->post(route('admin.users.two-factor', $this->target))->assertSessionHasNoErrors();
    $this->post(route('admin.users.sessions', $this->target))->assertSessionHasNoErrors();
    expect($this->target->fresh()->two_factor_confirmed_at)->toBeNull();
    $this->post(route('admin.users.two-factor', $this->admin))->assertStatus(422);
});

it('filters users, spaces and security events', function () {
    User::factory()->unverified()->create(['name' => 'Not yet']);
    $this->get(route('admin.users', ['status' => 'unverified']))->assertOk()->assertSee('Not yet')->assertDontSee('target@example.test');
    workspaceFor($this->target, ['name' => 'Blue house']);
    workspaceFor($this->target, ['name' => 'Red house']);
    $this->get(route('admin.workspaces', ['q' => 'Blue']))->assertOk()->assertSee('Blue house')->assertDontSee('Red house');
    SecurityLogger::event(SecurityEvent::ACCOUNT_DELETED, $this->target->id);
    $this->get(route('admin.security', ['type' => SecurityEvent::LOGIN_FAILED]))->assertOk()->assertDontSee('target@example.test');
    $this->get(route('admin.security', ['type' => SecurityEvent::ACCOUNT_DELETED]))->assertOk()->assertSee('target@example.test');
});

it('keeps these tools for admins', function () {
    $this->actingAs($this->target);
    $this->get(route('admin.texts'))->assertNotFound();
    ($this->text)('goals.new', null, 'x')->assertNotFound();
    $this->put(route('admin.users.update', $this->admin), ['name' => 'x', 'email' => 'x@example.test'])->assertNotFound();
    $this->post(route('admin.users.two-factor', $this->admin))->assertNotFound();
});

it('says which mail check failed', function () {
    config(['mail.default' => 'log']);
    $this->get(route('admin.settings.edit', 'mail'))->assertOk()
        ->assertSee(__('admin_settings.mail_check.sending_fail', [], 'en'))->assertDontSee(__('admin_settings.mail_check.sending', [], 'en'));
});
