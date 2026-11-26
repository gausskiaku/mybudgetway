<?php

namespace App\Modules\Wealth\Models;

use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something the workspace owns, valued by hand once a month: a bank
 * account, savings, investments, a house, a vehicle...
 */
class Asset extends Model
{
    use Auditable, BelongsToWorkspace, HasPublicId;

    public const KINDS = ['checking', 'savings', 'investment', 'house', 'vehicle', 'other'];

    protected $fillable = ['name', 'kind', 'note', 'archived_at', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'note' => 'encrypted',
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(AssetValue::class);
    }
}
