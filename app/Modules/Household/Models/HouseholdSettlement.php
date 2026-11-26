<?php

namespace App\Modules\Household\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Money given by one member to another to even out a month's shared
 * spending ("Y pays X 120"). Between people: it does not move the space's balance.
 */
class HouseholdSettlement extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    protected $fillable = ['month', 'from_user_id', 'to_user_id', 'amount', 'settled_on', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'from_user_id', 'to_user_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'settled_on' => 'immutable_date',
            'amount' => 'decimal:2',
        ];
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_user_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }
}
