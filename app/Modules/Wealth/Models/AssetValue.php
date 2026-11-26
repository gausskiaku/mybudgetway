<?php

namespace App\Modules\Wealth\Models;

use App\Modules\Shared\Concerns\Auditable;
use App\Modules\Shared\Concerns\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Value of an asset for one month (the history of the net worth).
 */
class AssetValue extends Model
{
    use Auditable, BelongsToWorkspace;

    protected $fillable = ['asset_id', 'month', 'value', 'created_by'];

    protected $hidden = ['id', 'workspace_id', 'asset_id', 'created_by'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'value' => 'decimal:2',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class);
    }
}
