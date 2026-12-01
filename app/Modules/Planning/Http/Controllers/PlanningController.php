<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Engine\Support\Months;
use App\Modules\Goals\Models\Goal;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Insights\Services\PlannerInsights;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Planning\Models\BalanceAdjustment;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\PlanRevision;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\FixedExpenses;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PlanningController extends Controller
{
    public function __construct(private PlanningService $planning, private LedgerReader $reader) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $view = $request->query('view', $request->user()->planning_view);
        $view = in_array($view, ['monthly', 'annual'], true) ? $view : 'monthly';

        return $view === 'annual'
            ? $this->annual($request, $workspace)
            : $this->monthly($request, $workspace);
    }

    private function monthly(Request $request, Workspace $workspace): View
    {
        $month = $this->monthFromRequest($request, $workspace);
        $ym = $month->format('Y-m');
        $result = $this->reader->result($workspace, max(Months::add(now()->format('Y-m'), 12), $ym));
        $row = $result->month($ym);

        $categories = Category::query()->active()->topLevel()->expense()->with(['children' => fn ($q) => $q->whereNull('archived_at')])->orderBy('sort')->orderBy('name')->get();
        // An archived income disappears from the month it was archived from (history kept).
        $sources = IncomeSource::query()->where(fn ($q) => $q->whereNull('archived_from')->orWhereDate('archived_from', '>', $month->toDateString()))
            ->orderByDesc('active')->orderBy('name')->get();
        $goals = Goal::query()->whereNotIn('status', Goal::DONE)->orderBy('priority')->orderBy('name')->get();

        $entries = PlanEntry::query()->whereDate('month', $month->toDateString())->with('incomeSource')->get();
        $incomeEntries = $entries->where('kind', PlanEntry::INCOME)->sortBy([['expected_date', 'asc'], ['id', 'asc']]);

        // Original plan (value at the start of the month) for each manual expense line.
        $originals = [];
        if ($month->lte(now()->startOfMonth())) {
            $all = $this->planning->originalAmounts($workspace, $month);
            foreach ($categories as $c) {
                if ($c->children->isNotEmpty()) {
                    continue; // its total is made of several lines
                }
                $original = $all[PlanEntry::lineKey(PlanEntry::EXPENSE, $c->id, null, null)] ?? null;
                if ($original !== null) {
                    $originals[$c->id] = $original;
                }
            }
        }

        $adjustments = BalanceAdjustment::query()->whereDate('month', $month->toDateString())->latest('id')->get();

        return view('planning.monthly', [
            'workspace' => $workspace,
            'month' => $month,
            'row' => $row,
            'result' => $result,
            'categories' => $categories,
            'sources' => $sources,
            'goals' => $goals,
            'incomeEntries' => $incomeEntries,
            'fixed' => app(FixedExpenses::class)->settings(),
            'subLines' => $this->subLines($workspace, $month, $categories),
            'originals' => $originals,
            'adjustments' => $adjustments,
            'canEdit' => $request->user()->can('editPlan', $workspace),
            'isClosed' => $row->closed,
            'leftToAssign' => PlannerInsights::leftToAssign($row->plannedIncome, $row->plannedExpenses, $row->plannedSavings, $workspace->currency, $row->plannedProvisions, $row->provisionRelease, $row->scheduledDebt, (string) BigDecimal::of($row->circlePlanned)->plus($row->circleReserve)),
            'sinkingFunds' => app(PlannerInsights::class)->sinkingFunds($workspace, $month, $result),
            'needsReview' => MonthClosure::query()->whereDate('month', $month->toDateString())->where('needs_review', true)->exists(),
            'isCurrent' => $ym === now()->format('Y-m'),
            // Incomes with no recurring item running this month: not started yet, or paused /
            // archived for a while then restored (no "Prime 0,00" while it does not run).
            'startsLater' => RecurringRule::query()->where('kind', PlanEntry::INCOME)->whereIn('income_source_id', $sources->pluck('id'))
                ->get(['income_source_id', 'anchor_date', 'end_date'])->groupBy('income_source_id')
                ->reject(fn ($rules) => $rules->contains(fn ($r) => $r->anchor_date->lte($month->endOfMonth())
                    && ($r->end_date === null || $r->end_date->gte($month->startOfMonth()))))
                ->keys()->all(),
        ]);
    }

    /**
     * Planned and spent this month on each sub-line (already part of its main line).
     *
     * @return array<int, array{planned: string, actual: string}>
     */
    private function subLines(Workspace $workspace, CarbonImmutable $month, Collection $categories): array
    {
        $ids = $categories->flatMap(fn (Category $c) => $c->children->pluck('id'))->all();
        if ($ids === []) {
            return [];
        }
        $planned = PlanEntry::query()->whereIn('category_id', $ids)->whereDate('month', $month->toDateString())
            ->groupBy('category_id')->selectRaw('category_id, SUM(amount) as total')->pluck('total', 'category_id');
        $actual = DB::table('transactions')->where('workspace_id', $workspace->id)->whereNull('deleted_at')->where('type', 'expense')
            ->whereIn('category_id', $ids)->whereBetween('occurred_on', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->groupBy('category_id')->selectRaw('category_id, SUM(amount) as total')->pluck('total', 'category_id');

        return collect($ids)->mapWithKeys(fn ($id) => [$id => [
            'planned' => Dec::normalize($planned[$id] ?? '0'),
            'actual' => Dec::normalize($actual[$id] ?? '0'),
        ]])->all();
    }

    private function annual(Request $request, Workspace $workspace): View
    {
        $year = (int) $request->query('year', (string) now()->year);
        $year = max($workspace->startMonth()->year, min($year, now()->year + 5));
        $from = sprintf('%04d-01', $year);
        $to = sprintf('%04d-12', $year);

        $result = $this->reader->result($workspace, max(Months::add(now()->format('Y-m'), 12), $to));
        $rows = $result->range($from, $to);

        $categories = Category::query()->active()->topLevel()->expense()->orderBy('sort')->orderBy('name')->get();
        $sources = IncomeSource::query()->where(fn ($q) => $q->where('active', true)->orWhereDate('archived_from', '>', $from.'-01'))->orderBy('name')->get();

        // Planned income per source and month (exact sums).
        $income = [];
        foreach (PlanEntry::query()->where('kind', PlanEntry::INCOME)
            ->whereBetween('month', ["{$year}-01-01", "{$year}-12-31"])
            ->selectRaw("income_source_id, DATE_FORMAT(month, '%Y-%m') as ym, SUM(amount) as total")
            ->groupBy('income_source_id', 'month')->get() as $r) {
            $income[$r->income_source_id][$r->ym] = Dec::normalize($r->total);
        }

        return view('planning.annual', [
            'workspace' => $workspace,
            'year' => $year,
            'yearDate' => CarbonImmutable::create($year, 1, 1),
            'rows' => $rows,
            'totals' => $result->totals($from, $to),
            'categoryTotals' => $result->categoryTotals($from, $to),
            'categories' => $categories,
            'sources' => $sources,
            'income' => $income,
            'startMonth' => $workspace->startMonth()->format('Y-m'),
            'canEdit' => $request->user()->can('editPlan', $workspace),
        ]);
    }

    /**
     * Change one line's plan: "this month only", "this month and after",
     * or "every month" of the year (Scenario D).
     */
    public function updateLine(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'target_type' => ['required', Rule::in(['category', 'income_source', 'goal'])],
            'target' => ['required', 'string', 'size:26'],
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'string', 'max:60'],
            'scope' => ['required', Rule::in([PlanningService::SCOPE_MONTH, PlanningService::SCOPE_FORWARD, PlanningService::SCOPE_YEAR])],
        ]);

        $target = $this->resolveTarget($data['target_type'], $data['target']);
        $amount = Dec::parseUserAmount($data['amount'], 'amount', allowNegative: false, allowZero: true);

        $this->planning->setLineTotal($workspace, $target, CarbonImmutable::parse($data['month'].'-01'), $amount, $data['scope'], $request->user());

        return back()->with('toast', __('planning.saved'));
    }

    /**
     * Saves the cells changed in the annual grid (category × month).
     */
    public function updateAnnual(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'cells' => ['required', 'array', 'max:400'],
            'cells.*.type' => ['required', Rule::in(['category', 'income_source'])],
            'cells.*.target' => ['required', 'string', 'size:26'],
            'cells.*.month' => ['required', 'date_format:Y-m'],
            'cells.*.amount' => ['nullable', 'string', 'max:60'],
        ]);

        $count = 0;
        foreach ($data['cells'] as $i => $cell) {
            $target = $this->resolveTarget($cell['type'], $cell['target']);
            $amount = Dec::parseUserAmount($cell['amount'] === null || trim($cell['amount']) === '' ? '0' : $cell['amount'], "cells.{$i}.amount", allowZero: true);
            $this->planning->setLineTotal($workspace, $target, CarbonImmutable::parse($cell['month'].'-01'), $amount, PlanningService::SCOPE_MONTH, $request->user());
            $count++;
        }

        return back()->with('toast', trans_choice('planning.cells_saved', $count, ['count' => $count]));
    }

    public function copyMonth(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m'],
            'to' => ['required', 'date_format:Y-m', 'different:from'],
        ]);

        // The source month must exist in this space (no "copy October" before a November start).
        $this->planning->assertWithinTimeline($workspace, CarbonImmutable::parse($data['from'].'-01'));
        $count = $this->planning->copyMonth($workspace, CarbonImmutable::parse($data['from'].'-01'), CarbonImmutable::parse($data['to'].'-01'), $request->user());

        return back()->with('toast', trans_choice('planning.copied_lines', $count, ['count' => $count]));
    }

    public function copyYear(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate(['year' => ['required', 'integer', 'between:2000,2100']]);
        $year = (int) $data['year'];

        $count = $this->planning->copyYear($workspace, $year - 1, $year, $request->user());

        return back()->with('toast', trans_choice('planning.copied_lines', $count, ['count' => $count]));
    }

    public function close(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $month = CarbonImmutable::parse($data['month'].'-01');
        if ($month->gt(now()->startOfMonth())) {
            throw ValidationException::withMessages(['month' => __('planning.errors.close_future')]);
        }
        // The month is not over yet: ask for an explicit confirmation.
        if ($month->isSameMonth(now()) && ! $request->boolean('confirm_early')) {
            throw ValidationException::withMessages(['month' => __('planning.errors.close_early', ['date' => Format::date(now()->toImmutable()->endOfMonth())])]);
        }
        $this->planning->closeMonth($workspace, $month, $request->user());

        return back()->with('toast', __('planning.month_closed'));
    }

    public function reopen(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $this->planning->reopenMonth($workspace, CarbonImmutable::parse($data['month'].'-01'));

        return back()->with('toast', __('planning.month_reopened'));
    }

    public function storeAdjustment(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'string', 'max:60'],
            'reason' => ['required', 'string', 'max:200'],
        ]);
        $month = CarbonImmutable::parse($data['month'].'-01');
        $this->planning->assertWithinTimeline($workspace, $month);

        TransactionService::markReview($workspace, $month->toDateString());
        BalanceAdjustment::create([
            'month' => $month->toDateString(),
            'amount' => Dec::parseUserAmount($data['amount'], 'amount', allowNegative: true),
            'reason' => $data['reason'],
            'created_by' => $request->user()->id,
        ]);

        return back()->with('toast', __('planning.adjustment_saved'));
    }

    public function destroyAdjustment(Workspace $workspace, BalanceAdjustment $adjustment): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        TransactionService::markReview($workspace, $adjustment->month->toDateString());
        $adjustment->delete();

        return back()->with('toast', __('common.deleted'));
    }

    public function history(Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $revisions = PlanRevision::query()->with('author:id,name')->latest('id')->paginate(50);

        // Resolve line names without exposing internal ids.
        $names = [
            'expense' => Category::query()->get()->pluck('name', 'id')->all(),
            'income' => IncomeSource::query()->pluck('name', 'id')->all(),
            'savings' => Goal::query()->pluck('name', 'id')->all(),
        ];

        return view('planning.history', compact('workspace', 'revisions', 'names'));
    }

    private function resolveTarget(string $type, string $publicId): Category|IncomeSource|Goal
    {
        return match ($type) {
            'category' => Category::query()->where('public_id', $publicId)->firstOrFail(),
            'income_source' => IncomeSource::query()->where('public_id', $publicId)->firstOrFail(),
            'goal' => Goal::query()->where('public_id', $publicId)->firstOrFail(),
        };
    }

    private function monthFromRequest(Request $request, Workspace $workspace): CarbonImmutable
    {
        $raw = (string) $request->query('month', now()->format('Y-m'));
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw) ? CarbonImmutable::parse($raw.'-01') : now()->toImmutable()->startOfMonth();

        return $month->max($workspace->startMonth())->min(now()->toImmutable()->startOfMonth()->addYears(5));
    }
}
