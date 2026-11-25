<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use App\Modules\Identity\Support\RegistrationGuard;
use App\Modules\Platform\Settings;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

it('shows the registration page with bot protection fields', function () {
    $this->get('/register')
        ->assertOk()
        ->assertSee('name="'.RegistrationGuard::HONEYPOT.'"', false)
        ->assertSee('name="'.RegistrationGuard::TIMESTAMP.'"', false);
});

it('registers a user who must then verify the email', function () {
    Notification::fake();

    $this->post('/register', registrationPayload())->assertRedirect('/app');

    $user = User::where('email', 'new.person@example.test')->first();
    expect($user)->not->toBeNull()
        ->and($user->email_verified_at)->toBeNull()
        ->and($user->public_id)->toHaveLength(26);

    Notification::assertSentTo($user, VerifyEmailNotification::class);

    // Not verified yet: no workspace exists and the app is closed.
    expect(Workspace::count())->toBe(0);
    $this->get('/app')->assertRedirect(route('verification.notice'));
});

it('stores the email in lower case and the locale of the request', function () {
    $this->withSession(['locale' => 'fr'])
        ->post('/register', registrationPayload(['email' => 'Mixed.Case@Example.TEST']));

    $user = User::firstWhere('email', 'mixed.case@example.test');
    expect($user)->not->toBeNull()->and($user->locale)->toBe('fr');
});

it('rejects a filled honeypot', function () {
    $this->post('/register', registrationPayload([RegistrationGuard::HONEYPOT => 'http://spam.test']))
        ->assertSessionHasErrors('email');

    expect(User::count())->toBe(0);
    expect(SecurityEvent::where('type', SecurityEvent::REGISTRATION_BLOCKED)->count())->toBe(1);
});

it('rejects a form submitted faster than the minimum fill time', function () {
    $this->post('/register', registrationPayload([RegistrationGuard::TIMESTAMP => RegistrationGuard::token(time())]))
        ->assertSessionHasErrors('email');

    expect(User::count())->toBe(0);
});

it('rejects a missing or forged form token', function () {
    $this->post('/register', registrationPayload([RegistrationGuard::TIMESTAMP => 'forged']))
        ->assertSessionHasErrors('email');

    expect(User::count())->toBe(0);
});

it('validates name, email, password and confirmation', function () {
    $this->post('/register', registrationPayload([
        'name' => '',
        'email' => 'not-an-email',
        'password' => 'short',
        'password_confirmation' => 'different',
    ]))->assertSessionHasErrors(['name', 'email', 'password']);
});

it('rejects an email that is already used', function () {
    User::factory()->create(['email' => 'taken@example.test']);

    $this->post('/register', registrationPayload(['email' => 'taken@example.test']))
        ->assertSessionHasErrors('email');
});

it('finding 12: lets a family sign up from one network, then rate limits per IP with a human wait time', function () {
    // The old limit (5) blocked the 6th member of a family: now 20 per hour by default.
    for ($i = 0; $i < 20; $i++) {
        $this->post('/register', registrationPayload(['email' => "p{$i}@example.test"]))->assertStatus(302);
        auth()->logout();
    }
    expect(User::where('email', 'like', 'p%@example.test')->count())->toBe(20);

    $response = $this->post('/register', registrationPayload(['email' => 'p21@example.test']))->assertStatus(429);
    expect(User::where('email', 'p21@example.test')->exists())->toBeFalse();
    $message = session('errors')->first('email');
    expect($message)->toContain('min')->not->toMatch('/\d{3,} sec/');
});

it('finding 12: the per-IP limit is an admin setting, and one address is limited too', function () {
    app(Settings::class)->set('access.registrations_per_hour', 2);
    $this->post('/register', registrationPayload(['email' => 'a1@example.test']));
    auth()->logout();
    $this->post('/register', registrationPayload(['email' => 'a2@example.test']));
    auth()->logout();
    $this->post('/register', registrationPayload(['email' => 'a3@example.test']))->assertStatus(429);

    app(Settings::class)->set('access.registrations_per_hour', 100);
    RateLimiter::clear('sensitive:register.store:127.0.0.1');
    foreach (range(1, 3) as $i) {
        $this->post('/register', registrationPayload(['email' => 'same@example.test', 'password' => 'x']));
    }
    $this->post('/register', registrationPayload(['email' => 'same@example.test']))->assertStatus(429);
});
