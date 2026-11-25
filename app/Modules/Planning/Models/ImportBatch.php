<?php

namespace App\Modules\Planning\Models;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportBatch extends Model
{
    use BelongsToWorkspace, HasPublicId;

    public const PLAN = 'plan';

    public const ACTUAL = 'actual';

    protected $fillable = ['kind', 'source', 'status', 'payload', 'summary', 'created_by', 'applied_at', 'undone_at'];

    protected $hidden = ['id', 'workspace_id', 'payload'];

    protected function casts(): array
    {
        return [
            'payload' => 'encrypted:array',
            'summary' => 'array',
            'applied_at' => 'datetime',
            'undone_at' => 'datetime',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
