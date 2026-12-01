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

/**
 * One planned amount for one month and one line (category, income source
 * or goal). Written only through PlanningService (revision log).
 */
class PlanEntry extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const INCOME = 'income';

    public const EXPENSE = 'expense';

    public const SAVINGS = 'savings';

    public const EXPECTED = 'expected';

    public const RECEIVED = 'received';

    public const CANCELLED = 'cancelled';

    protected $fillable = [
        'month', 'kind', 'category_id', 'income_source_id', 'goal_id', 'member_id', 'amount',
        'expected_date', 'recurring_rule_id', 'occurrence', 'status', 'line_key',
    ];

    protected $hidden = ['id', 'workspace_id'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'expected_date' => 'immutable_date',
            'amount' => 'decimal:2',
            'occurrence' => 'integer',
            'unpaid_at' => 'datetime',
        ];
    }

    public static function lineKey(string $kind, ?int $targetId, ?int $memberId, ?int $ruleId, int $occurrence = 0): string
    {
        return implode(':', [$kind, $targetId ?? 0, $memberId ?? 0, $ruleId ? 'r'.$ruleId : 'm', $occurrence]);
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

    public function recurringRule(): BelongsTo
    {
        return $this->belongsTo(RecurringRule::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(PlanRevision::class);
    }

    public function isManual(): bool
    {
        return $this->recurring_rule_id === null;
    }
}
