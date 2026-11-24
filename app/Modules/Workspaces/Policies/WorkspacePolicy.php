<?php

namespace App\Modules\Workspaces\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;

/**
 * Role matrix (owner / admin / member):
 *
 *  view, add own transactions, reports, export ......... all members
 *  edit others' transactions ............................ owner, admin
 *  edit plan, categories, goals, scenarios .............. owner, admin, member if workspace allows
 *  invite / remove members, change roles ................ owner, admin (never on the owner)
 *  workspace settings, delete workspace ................. owner
 *  transfer ownership ................................... owner
 *  leave ................................................ admin, member (owner must transfer first)
 */
class WorkspacePolicy
{
    private function role(User $user, Workspace $workspace): ?string
    {
        return $user->roleIn($workspace);
    }

    public function view(User $user, Workspace $workspace): bool
    {
        return $this->role($user, $workspace) !== null;
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $this->role($user, $workspace) === WorkspaceMember::OWNER;
    }

    public function delete(User $user, Workspace $workspace): bool
    {
        return $this->role($user, $workspace) === WorkspaceMember::OWNER;
    }

    public function transferOwnership(User $user, Workspace $workspace): bool
    {
        return $this->role($user, $workspace) === WorkspaceMember::OWNER;
    }

    public function manageMembers(User $user, Workspace $workspace): bool
    {
        return in_array($this->role($user, $workspace), [WorkspaceMember::OWNER, WorkspaceMember::ADMIN], true);
    }

    /**
     * Change the role of / remove another member. Nobody can act on the
     * owner this way, and nobody acts on themselves (use leave instead).
     */
    public function manageMember(User $user, Workspace $workspace, WorkspaceMember $target): bool
    {
        if (! $this->manageMembers($user, $workspace)) {
            return false;
        }

        return $target->workspace_id === $workspace->id
            && $target->role !== WorkspaceMember::OWNER
            && $target->user_id !== $user->id;
    }

    public function leave(User $user, Workspace $workspace): bool
    {
        $role = $this->role($user, $workspace);

        return $role !== null && $role !== WorkspaceMember::OWNER;
    }

    public function editPlan(User $user, Workspace $workspace): bool
    {
        $role = $this->role($user, $workspace);

        return match ($role) {
            WorkspaceMember::OWNER, WorkspaceMember::ADMIN => true,
            WorkspaceMember::MEMBER => (bool) $workspace->members_can_edit_plan,
            default => false,
        };
    }

    public function createTransaction(User $user, Workspace $workspace): bool
    {
        return $this->role($user, $workspace) !== null;
    }

    public function editAnyTransaction(User $user, Workspace $workspace): bool
    {
        return in_array($this->role($user, $workspace), [WorkspaceMember::OWNER, WorkspaceMember::ADMIN], true);
    }

    public function viewReports(User $user, Workspace $workspace): bool
    {
        return $this->role($user, $workspace) !== null;
    }
}
