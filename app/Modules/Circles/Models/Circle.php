<?php

namespace App\Modules\Circles\Models;

use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A rotating savings circle I take part in. What I paid before my turn is
 * money the group owes me; after my turn, what is left to pay is a debt.
 * Neither the contributions nor the pot are spending or income.
 */
class Circle extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const FREQUENCIES = ['weekly', 'biweekly', 'monthly'];

    public const ACTIVE = 'active';

    public const ENDED = 'ended';

    /** The group stopped before my turn: what I paid will not come back. */
    public const LOST = 'lost';

    protected $fillable = ['name', 'contribution', 'payout', 'frequency', 'start_date', 'rounds', 'my_round', 'pays_own_round', 'status', 'note', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'contribution' => 'decimal:2',
            'payout' => 'decimal:2',
            'start_date' => 'immutable_date',
            'rounds' => 'integer',
            'my_round' => 'integer',
            'pays_own_round' => 'boolean',
            'note' => 'encrypted',
        ];
    }

    public function movements(): HasMany
    {
        return $this->hasMany(CircleMovement::class);
    }

    public function dateOf(int $round): CarbonImmutable
    {
        return match ($this->frequency) {
            'weekly' => $this->start_date->addDays(7 * ($round - 1)),
            'biweekly' => $this->start_date->addDays(14 * ($round - 1)),
            default => $this->start_date->addMonthsNoOverflow($round - 1),
        };
    }

    /**
     * Everything the circle expects from me or owes me, in date order.
     *
     * @return list<array{round: int, type: string, date: CarbonImmutable, amount: string}>
     */
    public function turns(): array
    {
        $out = [];
        for ($round = 1; $round <= $this->rounds; $round++) {
            if ($round !== $this->my_round || $this->pays_own_round) {
                $out[] = ['round' => $round, 'type' => CircleMovement::CONTRIBUTION, 'date' => $this->dateOf($round), 'amount' => (string) $this->contribution];
            }
            if ($round === $this->my_round) {
                $out[] = ['round' => $round, 'type' => CircleMovement::PAYOUT, 'date' => $this->dateOf($round), 'amount' => (string) $this->payout];
            }
        }

        return $out;
    }
}
