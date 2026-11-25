<?php

namespace App\Modules\Workspaces\Events;

use App\Modules\Identity\Models\User;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Foundation\Events\Dispatchable;

class WorkspaceCreated
{
    use Dispatchable;

    public function __construct(public Workspace $workspace, public User $owner) {}
}
