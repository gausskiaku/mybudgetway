<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use App\Modules\Platform\Settings;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;

beforeEach(function () {
    config(['services.google.client_id' => 'test-id.apps.googleusercontent.com', 'services.google.client_secret' => 'test-secret']);

    // What Google sends back once the person has chosen their account.
    $this->google = function (string $email, bool $verified = true, string $name = 'Awa Diallo') {
        $user = (new GoogleUser)->setRaw(['sub' => '1234567890', 'email' => $email, 'email_verified' => $verified])
            ->map(['id' => '1234567890', 'name' => $name, 'email' => $email]);
        Socialite::shouldReceive('driver->user')->andReturn($user);
    };
});

it('shows the Google button on the login and register pages', function () {
    $this->get('/login')->assertOk()->assertSee(__('auth.google.continue'))->assertSee(route('auth.google'), false);
    $this->get('/register')->assertOk()->assertSee(__('auth.google.continue'));
});

it('hides the button and the routes while the Google keys are missing', function () {
    config(['services.google.client_id' => null]);

    $this->get('/login')->assertOk()->assertDontSee(__('auth.google.continue'));
    $this->get('/auth/google')->assertNotFound();
    $this->get('/auth/google/callback')->assertNotFound();
});

it('sends the person to Google', function () {
    $this->get('/auth/google')->assertRedirectContains('accounts.google.com');
});

it('creates a verified account with its personal space, without an activation email', function () {
    Notification::fake();
    ($this->google)('awa@gmail.com');

    $this->get('/auth/google/callback?code=abc&state=xyz')->assertRedirect('/app');

    $user = User::where('email', 'awa@gmail.com')->sole();
    $this->assertAuthenticatedAs($user);
    expect($user->name)->toBe('Awa Diallo')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Workspace::where('owner_id', $user->id)->exists())->toBeTrue();
    Notification::assertNotSentTo($user, VerifyEmailNotification::class);
    expect(SecurityEvent::where('type', SecurityEvent::LOGIN_SUCCESS)->where('user_id', $user->id)->exists())->toBeTrue();
});

it('signs in an existing account with the same address, whatever its case', function () {
    $user = User::factory()->create(['email' => 'me@example.test']);
    workspaceFor($user);
    ($this->google)('Me@Example.test');

    $this->get('/auth/google/callback?code=abc')->assertRedirect('/app');

    $this->assertAuthenticatedAs($user);
    expect(User::count())->toBe(1);
});

it('activates an account that was still waiting for its activation link', function () {
    $user = User::factory()->unverified()->create(['email' => 'late@example.test']);
    ($this->google)('late@example.test');

    $this->get('/auth/google/callback?code=abc')->assertRedirect('/app');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue()
        ->and(Workspace::where('owner_id', $user->id)->exists())->toBeTrue();
});

it('refuses an address that Google has not verified, and links nothing', function () {
    $user = User::factory()->create(['email' => 'me@example.test']);
    ($this->google)('me@example.test', verified: false);

    $this->get('/auth/google/callback?code=abc')->assertRedirect('/login')->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('keeps suspended accounts out', function () {
    User::factory()->create(['email' => 'me@example.test', 'suspended_at' => now()]);
    ($this->google)('me@example.test');

    $this->get('/auth/google/callback?code=abc')->assertRedirect('/login')->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(SecurityEvent::where('type', SecurityEvent::SUSPENDED_LOGIN_BLOCKED)->count())->toBe(1);
});

it('still asks for the two-factor code', function () {
    $user = User::factory()->create(['email' => 'me@example.test']);
    $user->forceFill(['two_factor_secret' => encrypt('secret'), 'two_factor_confirmed_at' => now()])->save();
    ($this->google)('me@example.test');

    $this->get('/auth/google/callback?code=abc')->assertRedirect(route('two-factor.login'));

    $this->assertGuest();
    expect(session('login.id'))->toBe($user->id);
});

it('opens the restore page for an account deleted less than 30 days ago', function () {
    User::factory()->create(['email' => 'me@example.test', 'deletion_requested_at' => now()->subDay()]);
    ($this->google)('me@example.test');

    $this->get('/auth/google/callback?code=abc')->assertRedirect(route('account.restore'));

    $this->assertGuest();
});

it('creates no account while sign-ups are closed', function () {
    app(Settings::class)->set('access.registration', 'closed');
    ($this->google)('new@gmail.com');

    $this->get('/auth/google/callback?code=abc')->assertRedirect('/login')->assertSessionHasErrors('email');
    expect(User::where('email', 'new@gmail.com')->exists())->toBeFalse();
});

it('creates an account in invitation mode when an invitation was opened', function () {
    app(Settings::class)->set('access.registration', 'invite');
    ($this->google)('guest@gmail.com');

    $this->withSession(['invitation_token' => str_repeat('a', 64)])
        ->get('/auth/google/callback?code=abc')->assertRedirect('/app');

    expect(User::where('email', 'guest@gmail.com')->exists())->toBeTrue();
});

it('goes back to the login page when the person cancels on Google', function () {
    $this->get('/auth/google/callback?error=access_denied')->assertRedirect('/login')->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('goes back to the login page when Google answers with an error', function () {
    Socialite::shouldReceive('driver->user')->andThrow(new RuntimeException('invalid state'));

    $this->get('/auth/google/callback?code=abc')->assertRedirect('/login')->assertSessionHasErrors('email');
    $this->assertGuest();
});
