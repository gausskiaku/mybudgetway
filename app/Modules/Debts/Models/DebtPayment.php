<?php

namespace App\Modules\Debts\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A (partial) repayment of a debt.
 */
class DebtPayment extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    protected $fillable = ['debt_id', 'debt_schedule_id', 'amount', 'interest', 'paid_on', 'scheduled_on', 'note', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'debt_id', 'debt_schedule_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'interest' => 'decimal:2',
            'paid_on' => 'immutable_date',
            'scheduled_on' => 'immutable_date',
            'note' => 'encrypted',
        ];
    }

    public function debt(): BelongsTo
    {
        return $this->belongsTo(Debt::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
