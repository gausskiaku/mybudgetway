<?php

namespace App\Modules\Household\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A stay in a shared space (months). No start: from the beginning.
 */
class MemberPeriod extends Model
{
    protected $fillable = ['workspace_id', 'user_id', 'from_month', 'left_month'];

    protected function casts(): array
    {
        return ['from_month' => 'immutable_date', 'left_month' => 'immutable_date'];
    }

    public function covers(string $ym): bool
    {
        return ($this->from_month === null || $this->from_month->format('Y-m') <= $ym)
            && ($this->left_month === null || $this->left_month->format('Y-m') >= $ym);
    }
}
