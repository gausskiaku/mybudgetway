<?php

namespace App\Modules\Planning\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Append-only log of plan amount changes. The "original plan" of a month is
 * derived from it (value at the start of the month).
 */
class PlanRevision extends Model
{
    use BelongsToWorkspace;

    public const UPDATED_AT = null;

    public const SOURCES = ['manual', 'recurring', 'copy', 'scenario', 'import'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'old_amount' => 'decimal:2',
            'new_amount' => 'decimal:2',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Plan revisions are append-only.'));
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
