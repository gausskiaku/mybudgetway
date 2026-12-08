<?php

namespace App\Modules\Household\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A closed month of a shared budget: the figures of each member, what the
 * family owes, the cash box and the transfers to make, frozen when closing.
 * The month's transactions are locked until it is reopened.
 */
class MonthSettlement extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    protected $fillable = ['month', 'strict', 'keeper_id', 'cash_before', 'withdrawals', 'surplus', 'cash_after', 'deficit_after', 'snapshot', 'closed_by', 'closed_at', 'settled_at', 'settled_by'];

    protected $hidden = ['id', 'workspace_id', 'keeper_id', 'closed_by', 'settled_by'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'strict' => 'boolean',
            'cash_before' => 'decimal:2',
            'withdrawals' => 'decimal:2',
            'surplus' => 'decimal:2',
            'cash_after' => 'decimal:2',
            'deficit_after' => 'decimal:2',
            'snapshot' => 'array',
            'closed_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function members(): HasMany
    {
        return $this->hasMany(MonthSettlementMember::class);
    }

    public function keeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'keeper_id');
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }
}
