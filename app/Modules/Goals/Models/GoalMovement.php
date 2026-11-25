<?php

namespace App\Modules\Goals\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * initial: money saved before using the app (counts toward the goal,
 *          does not touch the available balance)
 * contribution / withdrawal: moves money between the balance and the goal.
 */
class GoalMovement extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const INITIAL = 'initial';

    public const CONTRIBUTION = 'contribution';

    public const WITHDRAWAL = 'withdrawal';

    protected $fillable = ['goal_id', 'type', 'amount', 'occurred_on', 'member_id', 'note', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'goal_id', 'member_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'occurred_on' => 'immutable_date',
            'note' => 'encrypted',
        ];
    }

    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(User::class, 'member_id');
    }
}
