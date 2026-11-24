<?php

use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\VerifyEmailNotification;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

function verificationUrl(User $user): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->getKey(),
        'hash' => sha1($user->getEmailForVerification()),
    ]);
}

it('blocks an unverified user from every workspace route', function () {
    $user = User::factory()->unverified()->create();
    $workspace = workspaceFor($user);

    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'w/{workspace}'));

    expect($routes->count())->toBeGreaterThan(5);

    foreach ($routes as $route) {
        $uri = str_replace('{workspace}', $workspace->public_id, $route->uri());
        $uri = preg_replace('/\{[^}]+\}/', (string) Str::ulid(), $uri);
        $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');

        $response = $this->actingAs($user)->call($method, '/'.$uri);

        expect($response->status())->toBe(302, "{$method} /{$uri}")
            ->and($response->headers->get('Location'))->toBe(route('verification.notice'));
    }

    $this->actingAs($user)->get('/app')->assertRedirect(route('verification.notice'));
});

it('creates the personal workspace when the email is verified', function () {
    $user = User::factory()->unverified()->create(['locale' => 'fr']);

    $this->actingAs($user)->get(verificationUrl($user))->assertRedirect();

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    $workspace = Workspace::where('owner_id', $user->id)->sole();
    expect($workspace->type)->toBe('personal')
        ->and($workspace->name)->toBe('Mon budget')
        ->and($user->roleIn($workspace))->toBe(WorkspaceMember::OWNER);

    $this->actingAs($user->fresh())->get('/app')->assertRedirect(route('workspace.dashboard', $workspace));
});

it('creates only one personal workspace even if verified twice', function () {
    $user = User::factory()->unverified()->create();
    $this->actingAs($user)->get(verificationUrl($user));
    $this->actingAs($user)->get(verificationUrl($user));

    expect(Workspace::where('owner_id', $user->id)->count())->toBe(1);
});

it('rejects a tampered verification link', function () {
    $user = User::factory()->unverified()->create();
    $url = verificationUrl($user).'x';

    $this->actingAs($user)->get($url)->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('resends the verification email on request', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->post('/email/verification-notification')
        ->assertSessionHas('status', 'verification-link-sent');

    Notification::assertSentTo($user, VerifyEmailNotification::class);
});

it('throttles verification resends', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    for ($i = 0; $i < 6; $i++) {
        $this->actingAs($user)->post('/email/verification-notification');
    }
    $this->actingAs($user)->post('/email/verification-notification')->assertStatus(429);
});

it('shows a clear verification screen', function () {
    $user = User::factory()->unverified()->create(['email' => 'wait@example.test']);

    $this->actingAs($user)->get('/email/verify')
        ->assertOk()
        ->assertSee('wait@example.test')
        ->assertSee(__('auth.verify_resend'));
});
