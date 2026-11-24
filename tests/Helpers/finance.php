<?php

use App\Modules\Goals\Models\Goal;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Creates a workspace-owned record without relying on the request's
 * current workspace (the fill of workspace_id is explicit).
 */
function makeFor(Workspace $ws, string $class, array $attributes): Model
{
    $model = new $class($attributes);
    $model->workspace_id = $ws->id;
    $model->save();

    return $model;
}

function makeCategory(Workspace $ws, string $name = 'Groceries', array $attributes = []): Category
{
    return makeFor($ws, Category::class, array_merge(['name' => $name, 'kind' => 'expense', 'icon' => 'cart', 'color' => Category::COLORS[0]], $attributes));
}

function makeIncomeSource(Workspace $ws, string $name = 'Salary', array $attributes = []): IncomeSource
{
    return makeFor($ws, IncomeSource::class, array_merge(['name' => $name, 'frequency' => 'monthly', 'active' => true], $attributes));
}

function makeGoal(Workspace $ws, string $name = 'Emergency fund', array $attributes = []): Goal
{
    return makeFor($ws, Goal::class, array_merge(['name' => $name, 'target_amount' => '5000.00', 'status' => 'active', 'priority' => 2], $attributes));
}

function planLine(Workspace $ws, Category|IncomeSource|Goal $target, string $month, string $amount): PlanEntry
{
    return app(PlanningService::class)->setLineTotal($ws, $target, CarbonImmutable::parse($month.'-01'), $amount)[0];
}

function spend(Workspace $ws, ?Category $category, string $amount, string $date, ?User $member = null, array $extra = []): Transaction
{
    return makeFor($ws, Transaction::class, array_merge([
        'type' => 'expense', 'amount' => $amount, 'occurred_on' => $date,
        'category_id' => $category?->id, 'member_id' => $member?->id,
    ], $extra));
}

function earn(Workspace $ws, string $amount, string $date, ?PlanEntry $entry = null, array $extra = []): Transaction
{
    return makeFor($ws, Transaction::class, array_merge([
        'type' => 'income', 'amount' => $amount, 'occurred_on' => $date, 'plan_entry_id' => $entry?->id,
    ], $extra));
}

function engineFor(Workspace $ws, string $today, ?string $until = null)
{
    $reader = app(LedgerReader::class);
    $reader->forget();

    return $reader->result($ws->fresh(), $until, CarbonImmutable::parse($today));
}
