<?php

namespace App\Modules\Goals\Models;

use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Goal extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const STATUSES = ['active', 'paused', 'completed'];

    protected $fillable = ['name', 'description', 'target_amount', 'target_date', 'priority', 'image_path', 'status', 'monthly_amount', 'type', 'cover_months'];

    protected $hidden = ['id', 'workspace_id', 'image_path'];

    protected function casts(): array
    {
        return [
            'description' => 'encrypted',
            'target_amount' => 'decimal:2',
            'monthly_amount' => 'decimal:2',
            'target_date' => 'immutable_date',
            'priority' => 'integer',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(GoalItem::class);
    }

    public function fundingSources(): HasMany
    {
        return $this->hasMany(GoalFundingSource::class);
    }

    public function movements(): HasMany
    {
        return $this->hasMany(GoalMovement::class);
    }
}
