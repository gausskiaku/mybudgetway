<?php

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Support\Facades\Mail;

/**
 * Role matrix from the design document, checked through HTTP.
 * [action, owner, admin, member]
 */
dataset('workspace actions', [
    'view dashboard' => ['view', true, true, true],
    'view members' => ['members', true, true, true],
    'update settings' => ['settings', true, false, false],
    'invite member' => ['invite', true, true, false],
    'change a member role' => ['role', true, true, false],
    'remove a member' => ['remove', true, true, false],
    'transfer ownership' => ['transfer', true, false, false],
    'delete workspace' => ['delete', true, false, false],
]);

function performWorkspaceAction($test, string $action, User $actor, Workspace $ws, User $target)
{
    Mail::fake();

    return match ($action) {
        'view' => $test->actingAs($actor)->get(route('workspace.dashboard', $ws)),
        'members' => $test->actingAs($actor)->get(route('workspace.members', $ws)),
        'settings' => $test->actingAs($actor)->put(route('workspace.settings.update', $ws), [
            'name' => 'Renamed', 'type' => 'household', 'color' => Workspace::COLORS[1], 'currency' => 'CAD',
            'start_month' => '2026-01', 'opening_balance' => '10', 'warn_pct' => 80, 'exceed_pct' => 100,
        ]),
        'invite' => $test->actingAs($actor)->post(route('workspace.invitations.store', $ws), ['email' => 'new@example.test', 'role' => 'member']),
        'role' => $test->actingAs($actor)->put(route('workspace.members.role', [$ws, $target->public_id]), ['role' => 'admin']),
        'remove' => $test->actingAs($actor)->delete(route('workspace.members.remove', [$ws, $target->public_id])),
        'transfer' => $test->actingAs($actor)->post(route('workspace.transfer', $ws), ['member' => $target->public_id]),
        'delete' => $test->actingAs($actor)->delete(route('workspace.destroy', $ws), ['confirm_name' => $ws->name]),
    };
}

it('applies the role matrix', function (string $action, bool $owner, bool $admin, bool $member) {
    foreach (['owner' => $owner, 'admin' => $admin, 'member' => $member] as $role => $allowed) {
        $ownerUser = User::factory()->create();
        $ws = workspaceFor($ownerUser, ['name' => 'WS '.$role]);
        $actor = $role === 'owner' ? $ownerUser : addMember($ws, $role);
        $target = addMember($ws, WorkspaceMember::MEMBER); // a plain member to act on

        $response = performWorkspaceAction($this, $action, $actor, $ws, $target);

        if ($allowed) {
            expect($response->status())->toBeIn([200, 302], "{$role} should be allowed to {$action}");
            $response->assertSessionHasNoErrors();
        } else {
            expect($response->status())->toBe(403, "{$role} should be denied {$action}");
        }
    }
})->with('workspace actions');

it('never lets an admin act on the owner', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner);
    $admin = addMember($ws, WorkspaceMember::ADMIN);

    $this->actingAs($admin)->put(route('workspace.members.role', [$ws, $owner->public_id]), ['role' => 'member'])->assertForbidden();
    $this->actingAs($admin)->delete(route('workspace.members.remove', [$ws, $owner->public_id]))->assertForbidden();
    expect($owner->roleIn($ws))->toBe(WorkspaceMember::OWNER);
});

it('cannot promote someone to owner through a role change', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner);
    $member = addMember($ws);

    $this->actingAs($owner)->put(route('workspace.members.role', [$ws, $member->public_id]), ['role' => 'owner'])
        ->assertSessionHasErrors('role');
    expect($member->roleIn($ws))->toBe(WorkspaceMember::MEMBER);
});

it('computes the plan editing right from the workspace setting', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner, ['members_can_edit_plan' => true]);
    $member = addMember($ws);
    $admin = addMember($ws, WorkspaceMember::ADMIN);

    expect($member->can('editPlan', $ws))->toBeTrue();

    $ws->update(['members_can_edit_plan' => false]);
    expect($member->can('editPlan', $ws->fresh()))->toBeFalse()
        ->and($admin->can('editPlan', $ws->fresh()))->toBeTrue()
        ->and($owner->can('editPlan', $ws->fresh()))->toBeTrue();
});

it('records role changes as security events', function () {
    $owner = User::factory()->create();
    $ws = workspaceFor($owner);
    $member = addMember($ws);

    $this->actingAs($owner)->put(route('workspace.members.role', [$ws, $member->public_id]), ['role' => 'admin']);

    expect(SecurityEvent::where('type', 'role_changed')->where('user_id', $member->id)->exists())->toBeTrue();
});
