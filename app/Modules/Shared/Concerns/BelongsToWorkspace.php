<?php

namespace App\Modules\Shared\Concerns;

use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Shared\Tenancy\WorkspaceMismatchException;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Second isolation layer for every financial model.
 *
 * - Global scope: when a workspace is resolved for the request, queries only
 *   see rows of that workspace.
 * - Creating: workspace_id is filled from the current workspace.
 * - Saving / deleting: refused when the row belongs to another workspace.
 */
trait BelongsToWorkspace
{
    public static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope('workspace', function (Builder $builder) {
            $current = app(CurrentWorkspace::class);
            if ($current->has()) {
                $builder->where($builder->getModel()->getTable().'.workspace_id', $current->id());
            }
        });

        static::creating(function ($model) {
            $current = app(CurrentWorkspace::class);
            if (empty($model->workspace_id) && $current->has()) {
                $model->workspace_id = $current->id();
            }
        });

        $guard = function ($model) {
            $current = app(CurrentWorkspace::class);
            if ($current->has() && (int) $model->workspace_id !== (int) $current->id()) {
                throw new WorkspaceMismatchException;
            }
            if (empty($model->workspace_id)) {
                throw new WorkspaceMismatchException;
            }
        };

        static::saving($guard);
        static::deleting($guard);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
