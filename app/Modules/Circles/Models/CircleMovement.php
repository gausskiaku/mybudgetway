<?php

namespace App\Modules\Circles\Models;

use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A contribution really paid, or the pot really received.
 */
class CircleMovement extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const CONTRIBUTION = 'contribution';

    public const PAYOUT = 'payout';

    protected $fillable = ['circle_id', 'type', 'round', 'amount', 'occurred_on', 'counts', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'circle_id', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'occurred_on' => 'immutable_date', 'round' => 'integer', 'counts' => 'boolean'];
    }

    public function circle(): BelongsTo
    {
        return $this->belongsTo(Circle::class);
    }
}
