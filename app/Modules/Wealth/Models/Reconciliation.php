<?php

namespace App\Modules\Wealth\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\BalanceAdjustment;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * "My account shows X": the bank balance compared with the app's actual
 * balance at that moment, and the adjustment created for the difference.
 */
class Reconciliation extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    protected $fillable = ['month', 'reconciled_on', 'statement_balance', 'app_balance', 'difference', 'balance_adjustment_id', 'asset_id', 'note', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'balance_adjustment_id', 'asset_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'reconciled_on' => 'immutable_date',
            'statement_balance' => 'decimal:2',
            'app_balance' => 'decimal:2',
            'difference' => 'decimal:2',
            'note' => 'encrypted',
        ];
    }

    public function adjustment(): BelongsTo
    {
        return $this->belongsTo(BalanceAdjustment::class, 'balance_adjustment_id');
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
