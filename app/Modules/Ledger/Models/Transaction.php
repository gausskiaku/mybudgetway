<?php

namespace App\Modules\Ledger\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One actual income or expense. Amount is always positive; the type gives
 * the direction. Soft deletes make "undo" possible.
 */
class Transaction extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId, SoftDeletes;

    public const INCOME = 'income';

    public const EXPENSE = 'expense';

    public const PAYMENT_METHODS = ['card', 'debit', 'cash', 'transfer', 'cheque', 'other'];

    protected $fillable = [
        'type', 'amount', 'occurred_on', 'category_id', 'member_id', 'paid_by', 'description', 'merchant',
        'payment_method', 'notes', 'plan_entry_id', 'recurring_rule_id', 'created_by', 'is_auto',
    ];

    protected $hidden = ['id', 'client_uuid', 'workspace_id', 'category_id', 'member_id', 'paid_by', 'plan_entry_id', 'recurring_rule_id', 'created_by', 'import_batch_id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'occurred_on' => 'immutable_date',
            'notes' => 'encrypted',
            'is_auto' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function planEntry(): BelongsTo
    {
        return $this->belongsTo(PlanEntry::class);
    }
}
