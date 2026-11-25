<?php

use Brick\Math\BigDecimal;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Round 5: a goal with a target of 0 showed "reached 100 %". Give such goals a
| real target where one can be derived; the others keep 0 and are shown as
| "no target yet" (never reached). Nothing is deleted.
|
|  - emergency fund: 3 × the essential spending planned this month
|    (or 3 × all planned spending), else 12 × its monthly amount
|  - other goals: 12 × their monthly amount
*/
return new class extends Migration
{
    public function up(): void
    {
        $month = now()->startOfMonth()->toDateString();
        foreach (DB::table('goals')->where('target_amount', '<=', 0)->get(['id', 'workspace_id', 'type', 'monthly_amount']) as $goal) {
            $target = '0';
            if ($goal->type === 'emergency') {
                $planned = fn (bool $essentialOnly) => (string) DB::table('plan_entries as p')
                    ->join('categories as c', 'c.id', '=', 'p.category_id')
                    ->where('p.workspace_id', $goal->workspace_id)->where('p.kind', 'expense')->whereDate('p.month', $month)
                    ->when($essentialOnly, fn ($q) => $q->where(fn ($w) => $w->where('c.is_essential', true)
                        ->orWhereIn('c.parent_id', DB::table('categories')->where('is_essential', true)->select('id'))))
                    ->sum('p.amount');
                $base = BigDecimal::of($planned(true))->isPositive() ? $planned(true) : $planned(false);
                $target = (string) BigDecimal::of($base)->multipliedBy(3)->toScale(2);
            }
            if (! BigDecimal::of($target)->isPositive() && $goal->monthly_amount !== null) {
                $target = (string) BigDecimal::of((string) $goal->monthly_amount)->multipliedBy(12)->toScale(2);
            }
            if (BigDecimal::of($target)->isPositive()) {
                DB::table('goals')->where('id', $goal->id)->update(['target_amount' => $target, 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // Targets are data; nothing to undo.
    }
};
