<?php

namespace App\Modules\Goals\Models;

use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Goal extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const STATUSES = ['active', 'paused', 'completed', 'archived'];

    /** Goals that no longer take part in planning. */
    public const DONE = ['completed', 'archived'];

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

    /**
     * What the colour of the goal shows: late | active | paused | completed | archived.
     * An active goal is late when its date has passed, or when the planned
     * monthly amount is not enough to reach it in time.
     *
     * @param  array{reached: bool, required_monthly: ?string}  $math
     */
    public function state(array $math): string
    {
        if ($this->status !== 'active') {
            return $this->status;
        }
        if ($math['reached']) {
            return 'completed';
        }
        if ($this->target_date === null || $math['required_monthly'] === null) {
            return 'active';
        }

        return $this->target_date->isPast() || BigDecimal::of($math['required_monthly'])->isGreaterThan($this->monthly_amount ?? '0') ? 'late' : 'active';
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
