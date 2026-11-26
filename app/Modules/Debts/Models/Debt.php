<?php

namespace App\Modules\Debts\Models;

use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A debt between the workspace and one person.
 *
 *  i_owe       money I owe someone (I borrowed): repayments lower my balance.
 *  owed_to_me  money someone owes me (I lent): repayments raise my balance.
 */
class Debt extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const I_OWE = 'i_owe';

    public const OWED_TO_ME = 'owed_to_me';

    public const DIRECTIONS = [self::I_OWE, self::OWED_TO_ME];

    public const OPEN = 'open';

    public const SETTLED = 'settled';

    public const CANCELLED = 'cancelled';

    protected $fillable = ['direction', 'person_name', 'amount', 'started_on', 'due_date', 'affects_balance', 'status', 'settled_at', 'note', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'started_on' => 'immutable_date',
            'due_date' => 'immutable_date',
            'affects_balance' => 'boolean',
            'settled_at' => 'immutable_datetime',
            'note' => 'encrypted',
        ];
    }

    public function payments(): HasMany
    {
        return $this->hasMany(DebtPayment::class);
    }

    public function iOwe(): bool
    {
        return $this->direction === self::I_OWE;
    }
}
