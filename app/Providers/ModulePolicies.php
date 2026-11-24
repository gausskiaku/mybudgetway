<?php

namespace App\Providers;

use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Policies\WorkspacePolicy;

/**
 * Model => policy map for every module.
 */
class ModulePolicies
{
    /**
     * @return array<class-string, class-string>
     */
    public static function map(): array
    {
        return [
            Workspace::class => WorkspacePolicy::class,
        ];
    }
}
