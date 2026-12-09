<?php

namespace App\Modules\Offline\Services;

use App\Modules\Engine\CategoryStatus;
use App\Modules\Engine\Support\Months;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Planning\Models\Category;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The copy of a space kept on the device for offline reading: the figures of
 * the current month as the overview shows them, already formatted, and what
 * the offline expense form needs (categories, members).
 *
 * Kept to the minimum: no notes, merchants, descriptions, plan history, goal
 * or debt details. The device stores it encrypted and erases it at logout.
 */
class SnapshotBuilder
{
    public const VERSION = 1;

    /** Lines of the month and last transactions kept in the copy. */
    public const MAX_CATEGORIES = 40;

    public const MAX_RECENT = 10;

    public function __construct(private LedgerReader $reader, private TransactionService $transactions) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Workspace $workspace, User $user): array
    {
        $cur = $workspace->currency;
        $start = $workspace->startMonth()->format('Y-m');
        $month = max($start, now()->format('Y-m'));
        $result = $this->reader->result($workspace, Months::add($month, 12));
        $row = $result->month($month);
        $totals = $result->totals($month, $month);

        $headline = $row->headlineClosing();
        $negative = str_starts_with($headline, '-');
        $remaining = BigDecimal::of($totals['plannedExpenses'])->minus($totals['actualExpenses']);
        $monthResult = $row->isPast() ? $row->actualResult : $row->projectedResult;

        $categories = collect($result->categoryTotals($month, $month))
            ->filter(fn ($c) => BigDecimal::of($c->planned)->isPositive() || BigDecimal::of($c->actual)->isPositive())
            ->sortBy([
                fn ($a, $b) => (int) CategoryStatus::isAlert($b->status) <=> (int) CategoryStatus::isAlert($a->status),
                fn ($a, $b) => BigDecimal::of($b->actual)->compareTo($a->actual),
            ])
            ->take(self::MAX_CATEGORIES)
            ->map(fn ($c) => [
                'label' => $c->label,
                'planned' => Format::money($c->planned, $cur),
                'actual' => Format::money($c->actual, $cur),
                'remaining' => Format::money($c->remaining, $cur),
                'over' => BigDecimal::of($c->remaining)->isNegative(),
                'pct' => $c->usedPct === null ? null : min(100, max(0, BigDecimal::of($c->usedPct)->toScale(0, RoundingMode::HALF_UP)->toInt())),
                'status' => $c->status,
                'status_label' => __('finance.status.'.$c->status),
            ])->values()->all();

        $recent = Transaction::query()->with('category:id,name')
            ->orderByDesc('occurred_on')->orderByDesc('id')->limit(self::MAX_RECENT)
            ->get(['id', 'type', 'amount', 'occurred_on', 'category_id'])
            ->map(fn (Transaction $t) => [
                'date' => Format::date($t->occurred_on),
                'label' => $t->category?->name ?? __($t->type === Transaction::INCOME ? 'ledger.income' : 'ledger.expense'),
                'amount' => Format::money($t->type === Transaction::INCOME ? $t->amount : '-'.$t->amount, $cur, $t->type === Transaction::INCOME),
                'type' => $t->type,
            ])->all();

        return [
            'v' => self::VERSION,
            'generated_at' => now()->toIso8601String(),
            'locale' => app()->getLocale(),
            'workspace' => [
                'id' => $workspace->public_id,
                'name' => $workspace->name,
                'type' => $workspace->type,
                'color' => $workspace->color,
                'currency' => $cur,
            ],
            'month' => [
                'key' => $month,
                'label' => Format::month($month.'-01'),
                'state' => $row->isPast() ? __('dashboard.actual_results') : ($row->isCurrent() ? __('dashboard.in_progress') : __('dashboard.projection')),
            ],
            'headline' => [
                'caption' => $row->isPast() ? __('dashboard.balance_end', ['month' => Format::month($month.'-01')]) : __('dashboard.projected_end', ['month' => Format::month($month.'-01')]),
                'value' => Format::money($headline, $cur),
                'negative' => $negative,
                'label' => $negative ? ($row->isPast() ? __('finance.actual_negative') : __('finance.accumulated_deficit')) : __('finance.available_surplus'),
            ],
            'figures' => [
                ['label' => __('finance.planned_income'), 'value' => Format::money($totals['plannedIncome'], $cur)],
                ['label' => __('finance.actual_income'), 'value' => Format::money($totals['actualIncome'], $cur), 'tone' => 'accent'],
                ['label' => __('finance.planned_expenses'), 'value' => Format::money($totals['plannedExpenses'], $cur)],
                ['label' => __('finance.actual_expenses'), 'value' => Format::money($totals['actualExpenses'], $cur)],
                ['label' => __('finance.monthly_result'), 'value' => Format::money($monthResult, $cur), 'tone' => str_starts_with($monthResult, '-') ? 'danger' : 'accent'],
                ['label' => __('dashboard.remaining_budget'), 'value' => Format::money((string) $remaining, $cur), 'tone' => $remaining->isNegative() ? 'danger' : null],
                ['label' => __('planning.savings'), 'value' => Format::money($totals['actualSavings'], $cur).' / '.Format::money($totals['plannedSavings'], $cur)],
                ['label' => __('finance.still_expected'), 'value' => Format::money($row->stillExpectedIncome, $cur)],
            ],
            'categories' => $categories,
            'recent' => $recent,
            'form' => $this->form($workspace, $user),
        ];
    }

    /**
     * What the offline expense form offers: the same choices as Quick Add.
     *
     * @return array<string, mixed>
     */
    private function form(Workspace $workspace, User $user): array
    {
        $shared = $workspace->type !== 'personal';
        $pick = fn (string $kind) => $this->transactions->categoriesForPicker($workspace, $kind)
            ->map(fn (Category $c) => ['id' => $c->public_id, 'name' => $c->name])->values()->all();

        $members = $shared ? User::query()
            ->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))
            ->orderBy('name')->get(['id', 'public_id', 'name'])
            ->map(fn (User $m) => ['id' => $m->public_id, 'name' => $m->id === $user->id ? __('ledger.me', ['name' => $m->name]) : $m->name])
            ->all() : [];

        $split = $shared && Installed::split();

        return [
            'shared' => $shared,
            'split' => $split,
            'payer' => $split && Installed::settlement() && $workspace->payer_default === 'member' ? $user->public_id : 'joint',
            'member' => $shared ? 'shared' : $user->public_id,
            'start' => $workspace->startMonth()->toDateString(),
            'expense' => $pick('expense'),
            'income' => $pick('income'),
            'members' => $members,
            'payment_methods' => collect(Transaction::PAYMENT_METHODS)->map(fn ($pm) => ['id' => $pm, 'name' => __('ledger.payment_methods.'.$pm)])->all(),
        ];
    }
}
