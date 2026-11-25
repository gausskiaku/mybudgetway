<?php

namespace App\Modules\Scenarios\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A what-if scenario: a list of changes layered over the real plan
 * (never a copy of it).
 */
class Scenario extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const HORIZONS = [3, 6, 12, 24];

    protected $fillable = ['name', 'description', 'start_month', 'horizon_months', 'status', 'applied_at', 'applied_by', 'applied_summary', 'created_by'];

    protected $hidden = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return [
            'description' => 'encrypted',
            'start_month' => 'immutable_date',
            'horizon_months' => 'integer',
            'applied_at' => 'datetime',
            'applied_summary' => 'array',
        ];
    }

    public function isApplied(): bool
    {
        return $this->status === 'applied' || $this->applied_at !== null;
    }

    public function applier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'applied_by');
    }

    public function changes(): HasMany
    {
        return $this->hasMany(ScenarioChange::class)->orderBy('id');
    }
}
