<?php

namespace App\Modules\Insights\Statistics;

use App\Modules\Platform\Contracts\UsageCounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Counts only, across all spaces, for the admin statistics. Rules (checked
 * by tests/Arch/ArchitectureTest.php): every query ends in count(); no money
 * column, no text column, no per-row read, no sum / average / min / max.
 */
class FeatureUsageCounts implements UsageCounts
{
    public function usage(CarbonImmutable $from): array
    {
        $since = $from->toDateTimeString();

        return [
            'transactions' => DB::table('transactions')->whereNull('deleted_at')->where('created_at', '>=', $since)->count(),
            'auto_payments' => DB::table('transactions')->whereNull('deleted_at')->where('is_auto', true)->where('created_at', '>=', $since)->count(),
            'plan_lines' => DB::table('plan_entries')->where('created_at', '>=', $since)->count(),
            'recurring_rules' => DB::table('recurring_rules')->where('created_at', '>=', $since)->count(),
            'goals_created' => DB::table('goals')->where('created_at', '>=', $since)->count(),
            'goals_completed' => DB::table('goals')->where('status', 'completed')->where('updated_at', '>=', $since)->count(),
            // A project = a goal with its own budget lines.
            'projects' => DB::table('goals')->where('created_at', '>=', $since)
                ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('goal_items')->whereColumn('goal_items.goal_id', 'goals.id'))->count(),
            'scenarios_created' => DB::table('scenarios')->where('created_at', '>=', $since)->count(),
            'scenarios_applied' => DB::table('scenarios')->where('status', 'applied')->where('applied_at', '>=', $since)->count(),
            'imports' => DB::table('import_batches')->where('status', 'done')->where('created_at', '>=', $since)->count(),
            'allowance_proposed' => DB::table('allowance_links')->where('created_at', '>=', $since)->count(),
            'allowance_accepted' => DB::table('allowance_links')->whereNotNull('accepted_at')->where('accepted_at', '>=', $since)->count(),
        ];
    }

    public function adoption(CarbonImmutable $since): array
    {
        $users = fn (callable $spaceHas) => DB::table('users')
            ->where('last_active_at', '>=', $since->toDateTimeString())
            ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('workspace_members as wm')
                ->whereColumn('wm.user_id', 'users.id')
                ->whereExists(fn ($w) => $spaceHas($w)))
            ->count();
        $in = fn (string $table, ?callable $extra = null) => fn ($w) => tap(
            $w->select(DB::raw(1))->from($table)->whereColumn("{$table}.workspace_id", 'wm.workspace_id'),
            fn ($q) => $extra ? $extra($q) : null,
        );

        return [
            'goals' => $users($in('goals')),
            'whatif' => $users($in('scenarios')),
            'import' => $users($in('import_batches', fn ($q) => $q->where('import_batches.status', 'done'))),
            'recurring' => $users($in('recurring_rules')),
            'auto_payment' => $users($in('recurring_rules', fn ($q) => $q->where('recurring_rules.auto_pay', true))),
        ];
    }
}
