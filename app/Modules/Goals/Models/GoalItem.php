<?php

namespace App\Modules\Goals\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Optional project line item (house, wedding, furnishing...).
 */
class GoalItem extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    protected $fillable = ['goal_id', 'name', 'planned_amount', 'paid_amount', 'paid_by_member_id', 'status'];

    protected $hidden = ['id', 'workspace_id', 'goal_id', 'paid_by_member_id'];

    protected function casts(): array
    {
        return ['planned_amount' => 'decimal:2', 'paid_amount' => 'decimal:2'];
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by_member_id');
    }
}
