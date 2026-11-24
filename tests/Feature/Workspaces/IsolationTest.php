<?php

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Invitation;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Every route under /w/{workspace} returns 404 to someone who is not a
 * member, whatever the method and whatever the child ids.
 */
it('returns 404 to a non-member on every workspace route', function () {
    $owner = User::factory()->create();
    $workspace = workspaceFor($owner);
    $stranger = User::factory()->create();
    workspaceFor($stranger);

    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'w/{workspace}'));

    expect($routes->count())->toBeGreaterThan(5);

    foreach ($routes as $route) {
        $uri = str_replace('{workspace}', $workspace->public_id, $route->uri());
        $uri = preg_replace('/\{[^}]+\}/', (string) Str::ulid(), $uri);

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $status = $this->actingAs($stranger)->call($method, '/'.$uri)->status();
            expect($status)->toBe(404, "{$method} /{$uri} returned {$status}");
        }
    }
});

it('returns 404 for an unknown or sequential workspace id', function () {
    $user = User::factory()->create();
    $ws = workspaceFor($user);

    $this->actingAs($user)->get('/w/'.$ws->id)->assertNotFound();
    $this->actingAs($user)->get('/w/'.Str::ulid())->assertNotFound();
    $this->actingAs($user)->get('/w/'.$ws->public_id)->assertOk();
});

it('does not resolve a child record from another workspace (manipulated id)', function () {
    $alice = User::factory()->create();
    $aliceWs = workspaceFor($alice);
    $bob = User::factory()->create();
    $bobWs = workspaceFor($bob);

    $bobInvitation = Invitation::create([
        'workspace_id' => $bobWs->id, 'email' => 'x@example.test', 'role' => 'member',
        'token_hash' => hash('sha256', 'abc'), 'expires_at' => now()->addDay(), 'invited_by' => $bob->id,
    ]);

    // Alice uses her own workspace in the URL with Bob's invitation id.
    $this->actingAs($alice)
        ->delete(route('workspace.invitations.destroy', [$aliceWs, $bobInvitation]))
        ->assertNotFound();

    expect(Invitation::whereKey($bobInvitation->id)->exists())->toBeTrue();
});

it('does not let a member act on a user of another workspace', function () {
    $alice = User::factory()->create();
    $aliceWs = workspaceFor($alice);
    $bob = User::factory()->create();
    $bobWs = workspaceFor($bob);
    $bobMember = addMember($bobWs);

    $this->actingAs($alice)->delete(route('workspace.members.remove', [$aliceWs, $bobMember->public_id]))->assertNotFound();
    $this->actingAs($alice)->post(route('workspace.transfer', $aliceWs), ['member' => $bobMember->public_id])->assertNotFound();
    expect($bobMember->isMemberOf($bobWs))->toBeTrue();
});

it('never exposes sequential ids in workspace pages', function () {
    $user = User::factory()->create();
    $ws = workspaceFor($user);

    $html = $this->actingAs($user)->get(route('workspace.members', $ws))->getContent();

    expect($html)->toContain($ws->public_id)
        ->not->toContain('/w/'.$ws->id.'/')
        ->not->toContain('"id":'.$ws->id);
});

it('hides a soft deleted workspace', function () {
    $user = User::factory()->create();
    $ws = workspaceFor($user);
    $ws->delete();

    $this->actingAs($user)->get(route('workspace.dashboard', $ws->public_id))->assertNotFound();
});
