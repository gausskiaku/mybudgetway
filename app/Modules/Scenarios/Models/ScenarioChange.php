<?php

namespace App\Modules\Scenarios\Models;

use App\Modules\Shared\Concerns\BelongsToWorkspace;
use App\Modules\Shared\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScenarioChange extends Model
{
    use BelongsToWorkspace, HasPublicId;

    public const TARGETS = ['category', 'income_source', 'goal', 'new_expense', 'new_income'];

    public const MODES = ['set', 'add', 'percent'];

    protected $fillable = ['scenario_id', 'target_type', 'target_id', 'new_line_name', 'mode', 'amount', 'start_month', 'end_month', 'one_time'];

    protected $hidden = ['id', 'workspace_id', 'scenario_id', 'target_id'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'start_month' => 'immutable_date',
            'end_month' => 'immutable_date',
            'one_time' => 'boolean',
        ];
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(Scenario::class);
    }
}
