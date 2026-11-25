<?php

namespace App\Modules\Planning\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\HasPublicId;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Links a household allowance line (category + member) to an income source
 * in the member's personal workspace. Starts as a proposal (pending) that
 * only the member can accept. Spans two workspaces, so it does not use the
 * single-workspace global scope; every query filters explicitly.
 */
class AllowanceLink extends Model
{
    use Auditable, HasPublicId;

    public const PENDING = 'pending';

    public const ACTIVE = 'active';

    public const DECLINED = 'declined';

    protected $guarded = ['id', 'public_id'];

    protected $hidden = ['id', 'workspace_id', 'category_id', 'member_id', 'personal_workspace_id', 'income_source_id', 'proposed_by'];

    protected function casts(): array
    {
        return ['accepted_at' => 'datetime'];
    }

    public function household(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'workspace_id');
    }

    public function personal(): BelongsTo
    {
        return $this->belongsTo(Workspace::class, 'personal_workspace_id');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function proposer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withoutGlobalScope('workspace');
    }

    public function incomeSource(): BelongsTo
    {
        return $this->belongsTo(IncomeSource::class)->withoutGlobalScope('workspace');
    }

    public function needsRate(): bool
    {
        return $this->household && $this->personal && $this->household->currency !== $this->personal->currency;
    }
}
