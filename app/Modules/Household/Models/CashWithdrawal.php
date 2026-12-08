<?php

namespace App\Modules\Household\Models;

use App\Modules\Goals\Models\Goal;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money taken out of the family cash box: shared between members by
 * percentages (50/50, 70/30...) or put into a goal. Either handed out when
 * closing a month with a surplus, or decided during the month.
 */
class CashWithdrawal extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    protected $fillable = ['month', 'at_closing', 'month_settlement_id', 'amount', 'label', 'goal_id', 'goal_movement_id', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'month_settlement_id', 'goal_id', 'goal_movement_id', 'created_by'];

    protected function casts(): array
    {
        return ['month' => 'immutable_date', 'at_closing' => 'boolean', 'amount' => 'decimal:2'];
    }

    public function shares(): HasMany
    {
        return $this->hasMany(CashWithdrawalShare::class);
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class)->withoutGlobalScope('workspace');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
