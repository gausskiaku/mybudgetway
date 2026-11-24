<?php

namespace App\Providers;

use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Policies\TransactionPolicy;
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
            Transaction::class => TransactionPolicy::class,
        ];
    }
}
