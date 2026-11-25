<?php

namespace App\Modules\Insights\Services;

use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Report data. Every total comes from the engine (via LedgerReader);
 * the per-member split is a grouped query whose total is checked against
 * the engine's actual expenses.
 */
class ReportService
{
    public function __construct(private LedgerReader $reader, private GoalService $goals) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Workspace $workspace, string $from, string $to): array
    {
        $current = now()->format('Y-m');
        $result = $this->reader->result($workspace, max($to, Months::add($current, 12)));
        $cur = $workspace->currency;

        $rows = $result->range($from, $to);
        $totals = $result->totals($from, $to);
        $categories = collect($result->categoryTotals($from, $to))->sortByDesc(fn ($c) => M::of($c->actual, $cur)->getAmount()->multipliedBy(100)->toInt())->values();

        // Same months one year earlier (historical comparison).
        $prevFrom = Months::add($from, -12);
        $prevTo = Months::add($to, -12);
        $start = $workspace->startMonth()->format('Y-m');
        $previous = $prevTo >= $start ? $result->totals(max($prevFrom, $start), $prevTo) : null;

        $members = $this->byMember($workspace, $from, $to);

        // Status is judged month by month (105 % in November stays "exceeded"
        // even if December was quiet): the worst month and the months concerned.
        $monthly = [];
        foreach ($rows as $row) {
            foreach ($row->categories as $key => $c) {
                $rank = ['exceeded' => 3, 'unplanned' => 3, 'warning' => 2][$c->status] ?? 0;
                $monthly[$key] ??= ['status' => $c->status, 'rank' => $rank, 'months' => []];
                if ($rank > $monthly[$key]['rank']) {
                    $monthly[$key]['status'] = $c->status;
                    $monthly[$key]['rank'] = $rank;
                }
                if ($rank >= 2) {
                    $monthly[$key]['months'][] = $row->month;
                }
            }
        }

        return [
            'from' => $from,
            'to' => $to,
            'rows' => $rows,
            'totals' => $totals,
            'categories' => $categories,
            'monthlyStatus' => $monthly,
            'savingsRate' => PlannerInsights::savingsRate($totals['plannedSavings'], $totals['plannedIncome'], $totals['actualSavings'], $totals['actualIncome'], $cur),
            'nws' => app(PlannerInsights::class)->needsWantsSavings($result, $from, $to, $cur),
            'members' => $members,
            'previous' => $previous,
            'goals' => $this->goals->summaries($workspace, activeOnly: false),
            'currency' => $cur,
        ];
    }

    /**
     * Actual spending and income by member ("shared" = household).
     *
     * @return list<array{member: string, expenses: string, income: string}>
     */
    public function byMember(Workspace $workspace, string $from, string $to): array
    {
        $rows = DB::table('transactions as t')
            ->leftJoin('users as u', 'u.id', '=', 't.member_id')
            ->where('t.workspace_id', $workspace->id)->whereNull('t.deleted_at')
            ->whereBetween('t.occurred_on', [$from.'-01', Months::lastDay($to)])
            ->groupBy('t.member_id', 'u.name')
            ->selectRaw("t.member_id, u.name,
                SUM(CASE WHEN t.type = 'expense' THEN t.amount ELSE 0 END) as expenses,
                SUM(CASE WHEN t.type = 'income' THEN t.amount ELSE 0 END) as income")
            ->orderByDesc('expenses')
            ->get();

        return $rows->map(fn ($r) => [
            'member' => $r->member_id ? (string) $r->name : __('finance.shared'),
            'expenses' => Dec::normalize($r->expenses),
            'income' => Dec::normalize($r->income),
        ])->all();
    }

    /**
     * Transactions of the period for exports (the user's own data).
     *
     * @return Collection<int, object>
     */
    public function transactions(Workspace $workspace, string $from, string $to)
    {
        return DB::table('transactions as t')
            ->leftJoin('categories as c', 'c.id', '=', 't.category_id')
            ->leftJoin('users as u', 'u.id', '=', 't.member_id')
            ->where('t.workspace_id', $workspace->id)->whereNull('t.deleted_at')
            ->whereBetween('t.occurred_on', [$from.'-01', Months::lastDay($to)])
            ->orderBy('t.occurred_on')->orderBy('t.id')
            ->get(['t.occurred_on', 't.type', 't.amount', 'c.name as category', 'u.name as member', 't.description', 't.merchant', 't.payment_method']);
    }
}
