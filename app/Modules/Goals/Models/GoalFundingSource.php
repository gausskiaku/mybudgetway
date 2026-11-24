<?php

namespace App\Modules\Goals\Models;

use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GoalFundingSource extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const STATUSES = ['confirmed', 'possible'];

    protected $fillable = ['goal_id', 'name', 'amount', 'status'];

    protected $hidden = ['id', 'workspace_id', 'goal_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }
}
