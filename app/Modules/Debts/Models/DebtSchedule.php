<?php

namespace App\Modules\Debts\Models;

use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A planned recurring repayment of a debt ("100 a month to Mum, on the 5th,
 * from March"). Its occurrences appear in the plan and the projected
 * balance until the debt is repaid; each one is confirmed as a real repayment.
 */
class DebtSchedule extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const FREQUENCIES = ['weekly', 'biweekly', 'monthly', 'quarterly', 'yearly'];

    protected $fillable = ['debt_id', 'amount', 'frequency', 'day', 'starts_on', 'ends_on', 'paused_at', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'debt_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'day' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'paused_at' => 'immutable_datetime',
        ];
    }

    public function debt(): BelongsTo
    {
        return $this->belongsTo(Debt::class);
    }
}
