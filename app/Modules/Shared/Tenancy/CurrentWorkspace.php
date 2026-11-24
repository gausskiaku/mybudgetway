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

    public function has(): bool
    {
        return $this->workspace !== null;
    }
}
