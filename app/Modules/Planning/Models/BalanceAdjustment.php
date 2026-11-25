<?php

namespace App\Modules\Planning\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A correction recorded with a reason. Applied to the planned, actual and
 * projected chains alike, so the carry-forward is never broken.
 */
class BalanceAdjustment extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    protected $fillable = ['month', 'amount', 'reason', 'created_by'];

    protected $hidden = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'amount' => 'decimal:2',
            'reason' => 'encrypted',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
