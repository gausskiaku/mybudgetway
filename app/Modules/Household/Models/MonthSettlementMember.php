<?php

namespace App\Modules\Household\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One member's figures in a closed month (what the next month carries). */
class MonthSettlementMember extends Model
{
    public $timestamps = false;

    public const AMOUNTS = ['due', 'catch_up', 'paid', 'equal', 'position', 'owed_before', 'repaid', 'owed_after', 'catch_up_next'];

    protected $fillable = ['user_id', 'due', 'catch_up', 'paid', 'equal', 'position', 'owed_before', 'repaid', 'owed_after', 'catch_up_next'];

    protected function casts(): array
    {
        return array_fill_keys(self::AMOUNTS, 'decimal:2');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
