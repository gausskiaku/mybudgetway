<?php

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\SecurityEvent;

it('logs in with valid credentials and regenerates the session', function () {
    $user = User::factory()->create(['email' => 'me@example.test']);
    workspaceFor($user);

    $this->get('/login');
    $before = session()->getId();

    $this->post('/login', ['email' => 'me@example.test', 'password' => 'password-123'])
        ->assertRedirect('/app');

    $this->assertAuthenticatedAs($user);
    expect(session()->getId())->not->toBe($before);

    $event = SecurityEvent::where('type', SecurityEvent::LOGIN_SUCCESS)->sole();
    expect($event->user_id)->toBe($user->id)
        ->and($event->ip_hash)->toHaveLength(64)
        ->and($event->ip_hash)->not->toBe('127.0.0.1');
});

it('accepts the email in any case', function () {
    User::factory()->create(['email' => 'me@example.test']);

    $this->post('/login', ['email' => 'ME@Example.test', 'password' => 'password-123'])->assertRedirect('/app');
    $this->assertAuthenticated();
});

it('rejects a wrong password and records the failure', function () {
    User::factory()->create(['email' => 'me@example.test']);

    $this->post('/login', ['email' => 'me@example.test', 'password' => 'wrong-password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(SecurityEvent::where('type', SecurityEvent::LOGIN_FAILED)->count())->toBe(1);
});

it('locks out after too many attempts', function () {
    User::factory()->create(['email' => 'me@example.test']);

    for ($i = 0; $i < 5; $i++) {
        $this->post('/login', ['email' => 'me@example.test', 'password' => 'wrong-password']);
    }

    // Even the right password is refused while locked out.
    $this->post('/login', ['email' => 'me@example.test', 'password' => 'password-123'])
        ->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toContain(substr(__('auth.throttle'), 0, 10));
    $this->assertGuest();
    expect(SecurityEvent::where('type', SecurityEvent::LOCKOUT)->exists())->toBeTrue();
});

it('logs out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/logout')->assertRedirect('/');
    $this->assertGuest();
});

it('blocks a suspended user from logging in', function () {
    User::factory()->suspended()->create(['email' => 'blocked@example.test']);

    $this->post('/login', ['email' => 'blocked@example.test', 'password' => 'password-123'])
        ->assertSessionHasErrors(['email' => __('auth.suspended_no_email')]); // finding 31: no support address set

    $this->assertGuest();
    expect(SecurityEvent::where('type', SecurityEvent::SUSPENDED_LOGIN_BLOCKED)->count())->toBe(1);
});

it('ends the session of a user suspended while logged in', function () {
    $user = User::factory()->create();
    $workspace = workspaceFor($user);

    $user->forceFill(['suspended_at' => now()])->save();

    $this->actingAs($user)->get(route('workspace.dashboard', $workspace))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('redirects guests to the login page', function () {
    $this->get('/app')->assertRedirect(route('login'));
    $this->get('/settings')->assertRedirect(route('login'));
});

it('sets hardening headers and a strict content security policy', function () {
    $response = $this->get('/login');

    $csp = $response->headers->get('Content-Security-Policy');
    expect($csp)->toContain("default-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        ->not->toContain('https://')
        ->not->toContain('*');

    expect($response->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin');
});

it('marks the session cookie HttpOnly and SameSite', function () {
    expect(config('session.http_only'))->toBeTrue()
        ->and(config('session.same_site'))->toBe('lax')
        ->and(config('session.encrypt'))->toBeTrue();
});
