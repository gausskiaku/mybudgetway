<?php

namespace App\Modules\Shared\Tenancy;

use App\Modules\Workspaces\Models\WorkspaceMember;

/**
 * A page checks the same membership dozens of times. While it is being
 * rendered (GET requests only), the answer is read once. Writes and anything
 * outside a page always read the database.
 */
class RoleCache
{
    private bool $active = false;

    /** @var array<string, ?string> */
    private array $roles = [];

    public function start(): void
    {
        $this->roles = [];
        $this->active = true;
    }

    public function stop(): void
    {
        $this->roles = [];
        $this->active = false;
    }

    public function role(int $userId, int $workspaceId): ?string
    {
        $key = $userId.':'.$workspaceId;
        if ($this->active && array_key_exists($key, $this->roles)) {
            return $this->roles[$key];
        }
        $role = WorkspaceMember::query()->where('workspace_id', $workspaceId)->where('user_id', $userId)->value('role');
        if ($this->active) {
            $this->roles[$key] = $role;
        }

        return $role;
    }
}
