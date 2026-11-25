<?php

namespace App\Modules\Planning\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IncomeSource extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const FREQUENCIES = ['weekly', 'biweekly', 'twice_monthly', 'monthly', 'quarterly', 'annual', 'irregular'];

    protected $fillable = ['category_id', 'member_id', 'name', 'frequency', 'active', 'archived_from'];

    protected $hidden = ['id', 'workspace_id', 'category_id', 'member_id'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
