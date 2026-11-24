<?php

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\SecurityEvent;

it('opens the admin area only to platform admins', function () {
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->actingAs($admin)->get('/admin/users')->assertOk();
    $this->actingAs($admin)->get('/admin/workspaces')->assertOk();
    $this->actingAs($admin)->get('/admin/security')->assertOk();

    foreach (['/admin', '/admin/users', '/admin/workspaces', '/admin/security'] as $url) {
        $this->actingAs($user)->get($url)->assertNotFound();
    }
    auth()->logout();
    $this->get('/admin')->assertRedirect(route('login'));
});

it('does not give the platform admin access to workspace routes', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['name' => 'Private household']);
    $admin = User::factory()->platformAdmin()->create();

    $this->actingAs($admin)->get(route('workspace.dashboard', $ws))->assertNotFound();
    $this->actingAs($admin)->get(route('workspace.members', $ws))->assertNotFound();
    $this->actingAs($admin)->get(route('workspace.settings', $ws))->assertNotFound();
});

it('suspends and reactivates a user', function () {
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->create(['email' => 'target@example.test']);

    $this->actingAs($admin)->post(route('admin.users.suspend', $user))->assertRedirect();
    expect($user->fresh()->isSuspended())->toBeTrue();
    expect(SecurityEvent::where('type', SecurityEvent::SUSPENDED)->where('user_id', $user->id)->exists())->toBeTrue();

    auth()->logout();
    $this->post('/login', ['email' => 'target@example.test', 'password' => 'password-123'])->assertSessionHasErrors('email');
    $this->assertGuest();

    $this->actingAs($admin)->post(route('admin.users.activate', $user))->assertRedirect();
    expect($user->fresh()->isSuspended())->toBeFalse();
});

it('cannot suspend itself', function () {
    $admin = User::factory()->platformAdmin()->create();
    $this->actingAs($admin)->post(route('admin.users.suspend', $admin))->assertStatus(422);
});

it('shows workspace metadata without financial data', function () {
    $admin = User::factory()->platformAdmin()->create();
    $owner = User::factory()->create();
    workspaceFor($owner, ['name' => 'Visible metadata', 'opening_balance' => '98765.43']);

    $this->actingAs($admin)->get('/admin/workspaces')
        ->assertSee('Visible metadata')
        ->assertDontSee('98765')
        ->assertDontSee('98 765');
});

it('lets the admin use the users route keyed by public id only', function () {
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)->post('/admin/users/'.$user->id.'/suspend')->assertNotFound();
});
