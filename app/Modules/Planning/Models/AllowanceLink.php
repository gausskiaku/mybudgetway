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
 * in the member's personal workspace. Spans two workspaces, so it does not
 * use the single-workspace global scope; every query filters explicitly.
 */
class AllowanceLink extends Model
{
    use Auditable, HasPublicId;

    protected $guarded = ['id', 'public_id'];

    protected $hidden = ['id', 'workspace_id', 'category_id', 'member_id', 'personal_workspace_id', 'income_source_id'];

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

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withoutGlobalScope('workspace');
    }

    public function incomeSource(): BelongsTo
    {
        return $this->belongsTo(IncomeSource::class)->withoutGlobalScope('workspace');
    }
}
