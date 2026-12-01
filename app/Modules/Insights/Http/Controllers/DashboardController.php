<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Debts\Services\DebtService;
use App\Modules\Engine\CategoryStatus;
use App\Modules\Engine\Support\Months;
use App\Modules\Engine\VarianceBreakdown;
use App\Modules\Engine\Warnings;
use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Insights\Services\BalanceNarrator;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Insights\Services\PlannerInsights;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\PlanRevision;
use App\Modules\Shared\Support\Format;
use App\Modules\Wealth\Services\WealthService;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __construct(private LedgerReader $reader) {}

    public function show(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $current = now()->format('Y-m');
        $start = $workspace->startMonth()->format('Y-m');
        [$period, $from, $to] = $this->period($request, $start, $current);

        $until = max(Months::add($current, 12), $to);
        $result = $this->reader->result($workspace, $until);
        $cur = $workspace->currency;

        // Figures of the selected period (one month, a year, or a custom range).
        $totals = $result->totals($from, $to);
        $categoryTotals = $result->categoryTotals($from, $to);
        $focus = $result->month(min(max($to, $start), $until));
        $isSingleMonth = $from === $to;

        $statusCounts = ['full' => 0, 'normal' => 0, 'warning' => 0, 'exceeded' => 0, 'unplanned' => 0];
        foreach ($categoryTotals as $c) {
            if (isset($statusCounts[$c->status])) {
                $statusCounts[$c->status]++;
            }
        }
        $categories = Category::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->get()->keyBy('id');
        $alerts = collect($categoryTotals)->filter(fn ($c) => CategoryStatus::isAlert($c->status))
            ->sortByDesc(fn ($c) => $c->usedPct === null ? PHP_INT_MAX : (int) $c->usedPct)->values();

        // Timeline: 6 months back, 6 months ahead (bounded by the timeline).
        $chartFrom = max($start, Months::add($isSingleMonth ? $to : $from, -5));
        $chartTo = min($until, Months::add($isSingleMonth ? $to : $to, 6));
        if (! $isSingleMonth) {
            $chartFrom = max($start, $from);
            $chartTo = min($until, $to);
        }
        $chartRows = $result->range($chartFrom, $chartTo);
        $chart = [
            'type' => 'line',
            'currency' => $cur,
            'labels' => array_map(fn ($r) => Format::month($r->month.'-01', true), $chartRows),
            'datasets' => [
                ['label' => __('finance.planned'), 'data' => array_map(fn ($r) => $r->plannedClosing, $chartRows), 'color' => 'planned', 'dash' => 'dashed'],
                ['label' => __('finance.actual'), 'data' => array_map(fn ($r) => $r->isFuture() ? null : $r->actualClosing, $chartRows), 'color' => 'actual'],
                ['label' => __('finance.projected'), 'data' => array_map(fn ($r) => $r->isPast() ? null : $r->projectedClosing, $chartRows), 'color' => 'projected', 'dash' => 'dotted', 'fillBelowZero' => true],
            ],
        ];

        $narrative = array_map(fn ($r) => ['month' => $r->month, 'text' => BalanceNarrator::sentence($r, $cur), 'row' => $r], $chartRows);

        // Planned vs actual compares months that have happened (up to today).
        $healthMonth = max($start, min($to, $current));
        $healthRow = $result->month($healthMonth);
        $variance = VarianceBreakdown::compute($this->reader->input($workspace, $until), $healthMonth);

        $expectedIncome = PlanEntry::query()->with('incomeSource:id,name')
            ->where('kind', PlanEntry::INCOME)->where('status', PlanEntry::EXPECTED)
            ->whereDate('month', '<=', now()->startOfMonth()->toDateString())
            ->whereDate('month', '>=', now()->subMonths(2)->startOfMonth()->toDateString())
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('transactions')->whereColumn('transactions.plan_entry_id', 'plan_entries.id')->whereNull('transactions.deleted_at'))
            ->orderBy('expected_date')->limit(6)->get();

        $recent = Transaction::query()->with(['category:id,name,icon,color', 'member:id,name'])->latest('id')->limit(8)->get();
        // Recent plan changes, consecutive ones by the same person on the same
        // month and line merged ("Lea changed the December plan for Groceries ×3").
        $changes = collect();
        foreach (PlanRevision::query()->with('author:id,name')->where('source', '!=', 'recurring')->latest('id')->limit(60)->get() as $rev) {
            [$kind, $target] = array_pad(explode(':', (string) $rev->line_key), 2, null);
            $key = $rev->changed_by.'|'.$rev->month->format('Y-m').'|'.$kind.':'.$target;
            if ($changes->isNotEmpty() && $changes->last()['key'] === $key) {
                $last = $changes->pop();
                $last['count']++;
                $changes->push($last);

                continue;
            }
            if ($changes->count() === 4) {
                break;
            }
            $line = match ($kind) {
                'income' => IncomeSource::query()->find($target)?->name,
                'savings' => Goal::query()->find($target)?->name,
                default => Category::query()->find($target)?->name,
            };
            $changes->push(['key' => $key, 'rev' => $rev, 'line' => (string) $line, 'count' => 1]);
        }

        $goals = class_exists(GoalService::class) ? app(GoalService::class)->summaries($workspace, limit: 3) : collect();

        // Debts between people: totals of the open ones, shown only when there are some.
        $debts = null;
        if (feature_enabled('debts')) {
            $service = app(DebtService::class);
            $all = $service->summaries($workspace);
            $debts = ['totals' => $service->totals($workspace, $all), 'next' => $all->filter(fn ($s) => in_array($s['state'], ['open', 'overdue'], true))->take(3)->values()];
            if ($debts['totals']['open'] === 0) {
                $debts = null;
            }
        }

        $isEmpty = ! PlanEntry::query()->exists() && ! Transaction::query()->exists();

        // Financial-planner indicators (same engine figures).
        $planner = app(PlannerInsights::class);
        $plannerData = [
            'rate' => PlannerInsights::savingsRate($healthRow->plannedSavings, $healthRow->plannedIncome, $healthRow->actualSavings, $healthRow->actualIncome, $workspace->currency),
            'emergency' => $planner->emergencyCoverage($workspace, $result, $healthMonth),
            'behind' => $planner->goalsBehind($workspace),
            'sinking' => array_values(array_filter($planner->sinkingFunds($workspace, CarbonImmutable::parse($healthMonth.'-01')), fn ($f) => $f['alert'])),
        ];

        return view('dashboard.show', [
            'planner' => $plannerData,
            'workspace' => $workspace,
            'period' => $period,
            'from' => $from,
            'to' => $to,
            'isSingleMonth' => $isSingleMonth,
            'focus' => $focus,
            'totals' => $totals,
            'statusCounts' => $statusCounts,
            'alerts' => $alerts,
            'categories' => $categories,
            'chart' => $chart,
            'narrative' => $narrative,
            'variance' => $variance,
            'healthRow' => $healthRow,
            'warnings' => $isSingleMonth && $to >= $current ? Warnings::for($result, $to) : ($isSingleMonth ? [] : Warnings::for($result, $current)),
            'expectedIncome' => $expectedIncome,
            'recent' => $recent,
            'changes' => $changes,
            'goals' => $goals,
            'debts' => $debts,
            'netWorth' => app(WealthService::class)->current($workspace),
            'isEmpty' => $isEmpty,
            'currentMonth' => $current,
            'startMonth' => $start,
        ]);
    }

    /**
     * @return array{0: string, 1: string, 2: string} period kind, from, to (Y-m)
     */
    private function period(Request $request, string $start, string $current): array
    {
        $valid = fn ($m) => is_string($m) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m);
        $clamp = fn (string $m) => max($start, min($m, Months::add($current, 60)));

        $period = (string) $request->query('period', 'month');

        if ($period === 'year') {
            $year = (int) $request->query('year', substr($current, 0, 4));
            $year = max((int) substr($start, 0, 4), min($year, (int) substr($current, 0, 4) + 5));

            return ['year', $clamp(sprintf('%04d-01', $year)), $clamp(sprintf('%04d-12', $year))];
        }

        if ($period === 'custom' && $valid($request->query('from')) && $valid($request->query('to'))) {
            $from = $clamp($request->query('from'));
            $to = $clamp($request->query('to'));
            if ($to < $from) {
                [$from, $to] = [$to, $from];
            }
            if (Months::diff($from, $to) > 36) {
                $to = Months::add($from, 36);
            }

            return ['custom', $from, $to];
        }

        $month = $valid($request->query('month')) ? $clamp($request->query('month')) : $clamp($current);

        return ['month', $month, $month];
    }
}
