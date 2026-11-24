<?php

namespace App\Modules\Shared\Concerns;

use App\Modules\Shared\Audit\SecurityLogger;

/**
 * Records created / updated / deleted events in audit_logs with the names of
 * the changed fields only. Values are never written.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn ($model) => $model->writeAudit('created', array_keys($model->getAttributes())));
        static::updated(fn ($model) => $model->writeAudit('updated', array_keys($model->getChanges())));
        static::deleted(fn ($model) => $model->writeAudit('deleted', []));
    }

    protected function writeAudit(string $event, array $fields): void
    {
        $ignore = ['id', 'public_id', 'created_at', 'updated_at', 'workspace_id', 'remember_token'];
        $fields = array_values(array_diff($fields, $ignore));

        if ($event === 'updated' && $fields === []) {
            return;
        }

        $workspaceId = $this->getTable() === 'workspaces' ? $this->getKey() : $this->getAttribute('workspace_id');

        if ($event === 'deleted' && $this->getTable() === 'workspaces'
            && method_exists($this, 'isForceDeleting') && $this->isForceDeleting()) {
            $workspaceId = null;
        }

        SecurityLogger::audit(strtolower(class_basename($this)).'.'.$event, $this, $fields, $workspaceId);
    }
}
