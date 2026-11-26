<?php

namespace App\Modules\Household\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One member's value in the sharing rule of a household space: a
 * percentage, a monthly income or a fixed contribution, depending on the
 * rule, from a month on (the rule of a month is the latest one started
 * by then; months before the first rule are half and half).
 */
class SplitShare extends Model
{
    use Auditable, BelongsToWorkspace;

    protected $fillable = ['user_id', 'from_month', 'mode', 'value'];

    protected $hidden = ['id', 'workspace_id', 'user_id'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'from_month' => 'immutable_date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
