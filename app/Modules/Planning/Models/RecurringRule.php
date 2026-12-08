<?php

namespace App\Modules\Planning\Models;

use App\Modules\Goals\Models\Goal;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringRule extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const FREQUENCIES = ['weekly', 'biweekly', 'twice_monthly', 'monthly', 'quarterly', 'annual'];

    protected $fillable = [
        'kind', 'category_id', 'income_source_id', 'goal_id', 'member_id', 'paid_by', 'label', 'amount',
        'frequency', 'interval', 'anchor_date', 'end_date', 'paused_at', 'generated_through', 'created_by', 'auto_pay', 'ask_confirm', 'second_day',
    ];

    protected $hidden = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'anchor_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'generated_through' => 'immutable_date',
            'paused_at' => 'datetime',
            'interval' => 'integer',
            'auto_pay' => 'boolean',
            'ask_confirm' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function incomeSource(): BelongsTo
    {
        return $this->belongsTo(IncomeSource::class);
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(PlanEntry::class);
    }

    public function targetId(): ?int
    {
        return match ($this->kind) {
            PlanEntry::INCOME => $this->income_source_id,
            PlanEntry::SAVINGS => $this->goal_id,
            default => $this->category_id,
        };
    }

    public function isPaused(): bool
    {
        return $this->paused_at !== null;
    }

    public function targetName(): string
    {
        return $this->label
            ?? match ($this->kind) {
                PlanEntry::INCOME => $this->incomeSource?->name,
                PlanEntry::SAVINGS => $this->goal?->name,
                default => $this->category?->name,
            } ?? '';
    }

    /** Usual payer of a shared expense (null: whoever records it). */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }
}
