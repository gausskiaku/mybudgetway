<?php

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\AuditLog;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;

it('lets a member leave a workspace', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner);
    $member = addMember($ws);

    $this->actingAs($member)->post(route('workspace.leave', $ws))->assertRedirect(route('app'));
    expect($member->isMemberOf($ws))->toBeFalse();
    $this->actingAs($member)->get(route('workspace.dashboard', $ws))->assertNotFound();
});

it('does not let the owner leave without transferring ownership', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner);
    addMember($ws);

    $this->actingAs($owner)->post(route('workspace.leave', $ws))->assertSessionHasErrors('workspace');
    expect($owner->roleIn($ws))->toBe(WorkspaceMember::OWNER);
});

it('transfers ownership, after which the former owner can leave', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner);
    $partner = addMember($ws);

    $this->actingAs($owner)->post(route('workspace.transfer', $ws), ['member' => $partner->public_id])->assertSessionHasNoErrors();

    expect($partner->roleIn($ws))->toBe(WorkspaceMember::OWNER)
        ->and($owner->roleIn($ws))->toBe(WorkspaceMember::ADMIN)
        ->and($ws->fresh()->owner_id)->toBe($partner->id)
        ->and(WorkspaceMember::where('workspace_id', $ws->id)->where('role', 'owner')->count())->toBe(1);

    $this->actingAs($owner)->post(route('workspace.leave', $ws))->assertRedirect(route('app'));
    expect($owner->isMemberOf($ws))->toBeFalse();
});

it('cannot transfer ownership to oneself', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner);

    $this->actingAs($owner)->post(route('workspace.transfer', $ws), ['member' => $owner->public_id])->assertSessionHasErrors('member');
});

it('removes a member and clears their last workspace', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner);
    $member = addMember($ws);
    $member->forceFill(['last_workspace_id' => $ws->id])->save();

    $this->actingAs($owner)->delete(route('workspace.members.remove', [$ws, $member->public_id]))->assertRedirect();
    expect($member->fresh()->last_workspace_id)->toBeNull()
        ->and($member->isMemberOf($ws))->toBeFalse();
});

it('lets the owner delete a workspace after typing its name', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['name' => 'Trip 2027']);

    $this->actingAs($owner)->delete(route('workspace.destroy', $ws), ['confirm_name' => 'wrong'])->assertSessionHasErrors('confirm_name');
    expect(Workspace::whereKey($ws->id)->exists())->toBeTrue();

    $this->actingAs($owner)->delete(route('workspace.destroy', $ws), ['confirm_name' => 'Trip 2027'])->assertRedirect(route('app'));
    expect(Workspace::whereKey($ws->id)->exists())->toBeFalse()
        ->and(Workspace::withTrashed()->whereKey($ws->id)->exists())->toBeTrue();
});

it('creates and renames workspaces', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('workspaces.store'), [
        'name' => 'Cottage', 'type' => 'property', 'color' => Workspace::COLORS[2], 'currency' => 'CAD',
        'start_month' => '2026-03', 'opening_balance' => '-250.50',
    ])->assertRedirect();

    $ws = Workspace::where('name', 'Cottage')->sole();
    expect($ws->opening_balance)->toBe('-250.50')
        ->and($ws->start_month->toDateString())->toBe('2026-03-01')
        ->and($user->roleIn($ws))->toBe(WorkspaceMember::OWNER);

    $this->actingAs($user)->put(route('workspace.settings.update', $ws), [
        'name' => 'Lake cottage', 'type' => 'property', 'color' => Workspace::COLORS[2], 'currency' => 'CAD',
        'start_month' => '2026-03', 'opening_balance' => '0', 'warn_pct' => 75, 'exceed_pct' => 100,
    ])->assertSessionHasNoErrors();
    expect($ws->fresh()->name)->toBe('Lake cottage')->and($ws->fresh()->warn_pct)->toBe(75);
});

it('rejects thresholds where exceeded is not above warning', function () {
    $user = User::factory()->create();
    $ws = workspaceFor($user);

    $this->actingAs($user)->put(route('workspace.settings.update', $ws), [
        'name' => 'X', 'type' => 'household', 'color' => Workspace::COLORS[0], 'currency' => 'CAD',
        'start_month' => '2026-01', 'opening_balance' => '0', 'warn_pct' => 90, 'exceed_pct' => 90,
    ])->assertSessionHasErrors('exceed_pct');
});

it('remembers the last used workspace', function () {
    $user = User::factory()->create();
    $a = workspaceFor($user, ['name' => 'A']);
    $b = workspaceFor($user, ['name' => 'B']);

    $this->actingAs($user)->get(route('workspace.dashboard', $b))->assertOk();
    expect($user->fresh()->last_workspace_id)->toBe($b->id);
    $this->actingAs($user->fresh())->get('/app')->assertRedirect(route('workspace.dashboard', $b));

    $this->actingAs($user)->get(route('workspace.dashboard', $a));
    $this->actingAs($user->fresh())->get('/app')->assertRedirect(route('workspace.dashboard', $a));
});

it('writes audit logs with field names only', function () {
    $user = User::factory()->create();
    $ws = workspaceFor($user, ['name' => 'Secret name']);

    $this->actingAs($user)->put(route('workspace.settings.update', $ws), [
        'name' => 'Another secret', 'type' => 'household', 'color' => Workspace::COLORS[0], 'currency' => 'CAD',
        'start_month' => '2026-01', 'opening_balance' => '1234.56', 'warn_pct' => 80, 'exceed_pct' => 100,
    ]);

    $log = AuditLog::where('action', 'workspace.updated')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->changed_fields)->toContain('name', 'opening_balance');

    $raw = json_encode(AuditLog::all()->toArray());
    expect($raw)->not->toContain('Another secret')->not->toContain('1234.56');
});
