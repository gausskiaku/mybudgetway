<?php

namespace App\Modules\Shared\Tenancy;

use App\Modules\Workspaces\Models\Workspace;

/**
 * Holds the workspace resolved for the current request (scoped singleton).
 * Set by the workspace middleware (or Livewire components) after the
 * membership check. Financial models use it for their global scope.
 */
class CurrentWorkspace
{
    private ?Workspace $workspace = null;

    public function set(?Workspace $workspace): void
    {
        $this->workspace = $workspace;
    }

    public function get(): ?Workspace
    {
        return $this->workspace;
    }

    public function id(): ?int
    {
        return $this->workspace?->id;
    }

    /**
     * Runs $callback with another workspace as the current one (used by
     * services that deliberately write into a second workspace, such as
     * the allowance link), then restores the previous one.
     */
    public function runAs(?Workspace $workspace, callable $callback): mixed
    {
        $previous = $this->workspace;
        $this->workspace = $workspace;
        try {
            return $callback();
        } finally {
            $this->workspace = $previous;
        }
    }

    public function has(): bool
    {
        return $this->workspace !== null;
    }
}
