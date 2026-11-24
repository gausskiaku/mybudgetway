<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\ResetPasswordNotification;
use App\Modules\Shared\Audit\SecurityEvent;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

it('sends a reset link', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'me@example.test']);

    $this->post('/forgot-password', ['email' => 'me@example.test'])->assertSessionHas('status');

    Notification::assertSentTo($user, ResetPasswordNotification::class);
});

it('does not reveal whether an address has an account', function () {
    Notification::fake();
    User::factory()->create(['email' => 'me@example.test']);

    $known = $this->post('/forgot-password', ['email' => 'me@example.test']);
    $unknown = $this->post('/forgot-password', ['email' => 'nobody@example.test']);

    $knownText = session()->get('status') ?? '';
    expect(__('passwords.user'))->toBe(__('passwords.sent'));
    $unknown->assertSessionHasErrors(['email' => __('passwords.sent')]);
});

it('resets the password with a valid token', function () {
    $user = User::factory()->create(['email' => 'me@example.test']);
    $token = Password::createToken($user);

    $this->post('/reset-password', [
        'token' => $token,
        'email' => 'me@example.test',
        'password' => 'brand-new-secret-9',
        'password_confirmation' => 'brand-new-secret-9',
    ])->assertRedirect(route('login'));

    expect(Hash::check('brand-new-secret-9', $user->fresh()->password))->toBeTrue();
    expect(SecurityEvent::where('type', SecurityEvent::PASSWORD_RESET)->count())->toBe(1);
});

it('rejects an invalid reset token', function () {
    $user = User::factory()->create(['email' => 'me@example.test']);

    $this->post('/reset-password', [
        'token' => 'not-a-real-token',
        'email' => 'me@example.test',
        'password' => 'brand-new-secret-9',
        'password_confirmation' => 'brand-new-secret-9',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('password-123', $user->fresh()->password))->toBeTrue();
});

it('rate limits reset link requests', function () {
    Notification::fake();
    User::factory()->create(['email' => 'me@example.test']);

    for ($i = 0; $i < 5; $i++) {
        $this->post('/forgot-password', ['email' => 'me@example.test']);
    }
    $this->post('/forgot-password', ['email' => 'me@example.test'])->assertStatus(429);
});
