<?php

namespace App\Modules\Planning\Models;

use App\Modules\Shared\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;

class MonthClosure extends Model
{
    use BelongsToWorkspace;

    public $timestamps = false;

    protected $fillable = ['month', 'closed_at', 'closed_by'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'closed_at' => 'datetime',
            'needs_review' => 'boolean',
        ];
    }
}
