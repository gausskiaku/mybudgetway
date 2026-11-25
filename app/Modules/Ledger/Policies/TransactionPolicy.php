<?php

namespace App\Modules\Ledger\Policies;

use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;

/**
 * Members add and edit their own transactions; owners and admins can edit
 * everyone's. Every member sees every record of a shared workspace.
 */
class TransactionPolicy
{
    private function role(User $user, Transaction $tx): ?string
    {
        return WorkspaceMember::query()
            ->where('workspace_id', $tx->workspace_id)
            ->where('user_id', $user->id)
            ->value('role');
    }

    public function view(User $user, Transaction $tx): bool
    {
        return $this->role($user, $tx) !== null;
    }

    public function update(User $user, Transaction $tx): bool
    {
        $role = $this->role($user, $tx);

        return in_array($role, [WorkspaceMember::OWNER, WorkspaceMember::ADMIN], true)
            || ($role !== null && $tx->created_by === $user->id);
    }

    public function delete(User $user, Transaction $tx): bool
    {
        return $this->update($user, $tx);
    }

    public function restore(User $user, Transaction $tx): bool
    {
        return $this->update($user, $tx);
    }

    public function duplicate(User $user, Transaction $tx): bool
    {
        return $this->view($user, $tx) && (bool) Workspace::query()->whereKey($tx->workspace_id)->exists();
    }
}
