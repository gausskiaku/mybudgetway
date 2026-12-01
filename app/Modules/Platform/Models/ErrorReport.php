<?php

namespace App\Modules\Platform\Models;

use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

class ErrorReport extends Model
{
    use HasPublicId;

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['id'];

    protected function casts(): array
    {
        return ['first_at' => 'datetime', 'last_at' => 'datetime', 'notified_at' => 'datetime', 'resolved_at' => 'datetime', 'hits' => 'integer', 'status' => 'integer'];
    }
}
