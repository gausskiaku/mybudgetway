<?php

namespace App\Modules\Shared\Audit;

use App\Modules\Shared\Tenancy\CurrentWorkspace;
use Illuminate\Database\Eloquent\Model;

class SecurityLogger
{
    public static function event(string $type, ?int $userId = null): void
    {
        $request = request();

        SecurityEvent::create([
            'user_id' => $userId,
            'type' => $type,
            'ip_hash' => Hasher::hash($request?->ip()),
            'user_agent_hash' => Hasher::hash($request?->userAgent()),
        ]);
    }

    /**
     * @param  list<string>  $changedFields  field NAMES only
     */
    public static function audit(string $action, ?Model $subject = null, array $changedFields = [], ?int $workspaceId = null): void
    {
        $workspaceId ??= $subject?->getAttribute('workspace_id') ?? app(CurrentWorkspace::class)->id();

        AuditLog::create([
            'workspace_id' => $workspaceId,
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'changed_fields' => array_values($changedFields),
            'ip_hash' => Hasher::hash(request()?->ip()),
        ]);
    }
}
