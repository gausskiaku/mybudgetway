<?php

namespace App\Modules\Household\Models;

use App\Modules\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashWithdrawalShare extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'percent', 'amount'];

    protected function casts(): array
    {
        return ['percent' => 'decimal:2', 'amount' => 'decimal:2'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
