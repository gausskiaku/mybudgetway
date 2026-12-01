<?php

namespace App\Modules\Insights\Services;

use App\Modules\Circles\Services\CircleService;
use App\Modules\Debts\Services\DebtScheduleService;
use App\Modules\Debts\Services\DebtService;
use App\Modules\Engine\FinancialEngine;
use App\Modules\Engine\Input\EngineInput;
use App\Modules\Engine\Input\ExpenseLine;
use App\Modules\Engine\Input\IncomeLine;
use App\Modules\Engine\Input\MonthInput;
use App\Modules\Engine\Input\ProvisionLine;
use App\Modules\Engine\Input\SavingsLine;
use App\Modules\Engine\Result\EngineResult;
use App\Modules\Engine\Support\Months;
use App\Modules\Ledger\Services\DueService;
use App\Modules\Planning\Models\Category;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The single path from the database to every number shown in the app:
 * grouped SQL queries → EngineInput → FinancialEngine → EngineResult.
 * Dashboard, planning, reports, exports and what-if all use it.
 */
class LedgerReader
{
    public const UNCATEGORIZED = 'uncategorized';

    public function __construct(private FinancialEngine $engine) {}

    /**
     * Engine result from the workspace start month to $until (default:
     * 12 months after the current month).
     */
    public function result(Workspace $workspace, ?string $until = null, ?CarbonImmutable $today = null): EngineResult
    {
        // No caching: totals are never stored and always recomputed from the data.
        return $this->engine->run($this->input($workspace, $until, $today));
    }

    /**
     * Kept for callers/tests that want to be explicit; there is no cache.
     */
    public function forget(): void {}

    public function input(Workspace $workspace, ?string $until = null, ?CarbonImmutable $today = null): EngineInput
    {
        $today ??= CarbonImmutable::today();
        $start = $workspace->startMonth()->format('Y-m');
        $current = $today->format('Y-m');
        $end = max($until ?? Months::add($current, 12), $start);
        $endDate = Months::lastDay($end);
        $startDate = $start.'-01';
        $ws = $workspace->id;

        $labels = $this->categoryMeta($ws);

        $months = [];
        $get = function (string $ym) use (&$months) {
            return $months[$ym] ??= ['income' => [], 'expense' => [], 'savings' => [], 'other' => '0', 'adj' => '0', 'debt' => '0', 'due' => '0', 'debt_planned' => '0', 'debt_sched' => '0', 'paid' => '0', 'closed' => false];
        };

        // Planned expenses per month and root category.
        $rows = DB::table('plan_entries as p')
            ->join('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.workspace_id', $ws)->where('p.kind', 'expense')
            ->whereBetween('p.month', [$startDate, $endDate])
            ->groupBy('p.month', DB::raw('COALESCE(c.parent_id, c.id)'))
            ->selectRaw("DATE_FORMAT(p.month, '%Y-%m') as ym, COALESCE(c.parent_id, c.id) as cat, SUM(p.amount) as total")
            ->get();
        foreach ($rows as $r) {
            $get($r->ym);
            $months[$r->ym]['expense'][$r->cat]['planned'] = Dec::normalize($r->total);
        }

        // Actual expenses per month and root category (subcategories roll up).
        $rows = DB::table('transactions as t')
            ->leftJoin('categories as c', 'c.id', '=', 't.category_id')
            ->where('t.workspace_id', $ws)->where('t.type', 'expense')->whereNull('t.deleted_at')
            ->whereBetween('t.occurred_on', [$startDate, $endDate])
            ->groupBy(DB::raw("DATE_FORMAT(t.occurred_on, '%Y-%m')"), DB::raw('COALESCE(c.parent_id, c.id)'))
            ->selectRaw("DATE_FORMAT(t.occurred_on, '%Y-%m') as ym, COALESCE(c.parent_id, c.id) as cat, SUM(t.amount) as total")
            ->get();
        foreach ($rows as $r) {
            $get($r->ym);
            $cat = $r->cat ?? self::UNCATEGORIZED;
            $months[$r->ym]['expense'][$cat]['actual'] = Dec::normalize($r->total);
        }

        // Planned income lines with what was received against each.
        $rows = DB::table('plan_entries as p')
            ->leftJoin('income_sources as s', 's.id', '=', 'p.income_source_id')
            ->where('p.workspace_id', $ws)->where('p.kind', 'income')
            ->whereBetween('p.month', [$startDate, $endDate])
            ->selectRaw("p.id, DATE_FORMAT(p.month, '%Y-%m') as ym, p.amount, p.status, p.expected_date, s.name,
                (SELECT COALESCE(SUM(t.amount), 0) FROM transactions t WHERE t.plan_entry_id = p.id AND t.deleted_at IS NULL AND t.type = 'income') as received")
            ->orderBy('p.month')->orderBy('p.expected_date')->orderBy('p.id')
            ->get();
        foreach ($rows as $r) {
            $get($r->ym);
            $received = Dec::normalize($r->received);
            // Money already received against a line means it is no longer "still expected".
            $status = $r->status === IncomeLine::EXPECTED && $received !== '0.00' ? IncomeLine::RECEIVED : $r->status;
            $months[$r->ym]['income'][] = new IncomeLine(
                key: 'entry-'.$r->id,
                planned: Dec::normalize($r->amount),
                status: $status,
                actual: Dec::normalize($r->received),
                expectedDate: $r->expected_date,
                label: (string) $r->name,
            );
        }

        // Income received without a planned line.
        $rows = DB::table('transactions')
            ->where('workspace_id', $ws)->where('type', 'income')->whereNull('deleted_at')->whereNull('plan_entry_id')
            ->whereBetween('occurred_on', [$startDate, $endDate])
            ->groupBy(DB::raw("DATE_FORMAT(occurred_on, '%Y-%m')"))
            ->selectRaw("DATE_FORMAT(occurred_on, '%Y-%m') as ym, SUM(amount) as total")
            ->get();
        foreach ($rows as $r) {
            $get($r->ym);
            $months[$r->ym]['other'] = Dec::normalize($r->total);
        }

        // Planned savings per goal.
        $rows = DB::table('plan_entries')
            ->where('workspace_id', $ws)->where('kind', 'savings')
            ->whereBetween('month', [$startDate, $endDate])
            ->groupBy('month', 'goal_id')
            ->selectRaw("DATE_FORMAT(month, '%Y-%m') as ym, goal_id, SUM(amount) as total")
            ->get();
        foreach ($rows as $r) {
            $get($r->ym);
            $months[$r->ym]['savings'][$r->goal_id]['planned'] = Dec::normalize($r->total);
        }

        // Actual savings: contributions − withdrawals (initial amounts excluded).
        $rows = DB::table('goal_movements')
            ->where('workspace_id', $ws)->whereIn('type', ['contribution', 'withdrawal'])
            ->whereBetween('occurred_on', [$startDate, $endDate])
            ->groupBy(DB::raw("DATE_FORMAT(occurred_on, '%Y-%m')"), 'goal_id')
            ->selectRaw("DATE_FORMAT(occurred_on, '%Y-%m') as ym, goal_id,
                SUM(CASE WHEN type = 'contribution' THEN amount ELSE -amount END) as total, SUM(CASE WHEN type = 'withdrawal' THEN amount ELSE 0 END) as withdrawn")
            ->get();
        foreach ($rows as $r) {
            $get($r->ym);
            $months[$r->ym]['savings'][$r->goal_id]['withdrawn'] = Dec::normalize($r->withdrawn);
            $months[$r->ym]['savings'][$r->goal_id]['actual'] = Dec::normalize($r->total);
        }

        if (DebtService::installed()) {
            // Debts between people (signed): money borrowed or lent now, then repayments.
            $debtFlows = [];
            $rows = DB::table('debts')
                ->where('workspace_id', $ws)->where('affects_balance', true)
                ->whereBetween('started_on', [$startDate, $endDate])
                ->groupBy(DB::raw("DATE_FORMAT(started_on, '%Y-%m')"))
                ->selectRaw("DATE_FORMAT(started_on, '%Y-%m') as ym,
                    SUM(CASE WHEN direction = 'i_owe' THEN amount ELSE -amount END) as total")
                ->get();
            foreach ($rows as $r) {
                $debtFlows[$r->ym][] = Dec::normalize($r->total);
            }
            $rows = DB::table('debt_payments as p')->join('debts as d', 'd.id', '=', 'p.debt_id')
                ->where('p.workspace_id', $ws)
                ->whereBetween('p.paid_on', [$startDate, $endDate])
                ->groupBy(DB::raw("DATE_FORMAT(p.paid_on, '%Y-%m')"))
                ->selectRaw("DATE_FORMAT(p.paid_on, '%Y-%m') as ym,
                    SUM(CASE WHEN d.direction = 'i_owe' THEN -p.amount ELSE p.amount END) as total")
                ->get();
            foreach ($rows as $r) {
                $debtFlows[$r->ym][] = Dec::normalize($r->total);
            }
            foreach ($debtFlows as $ym => $parts) {
                $get($ym);
                $months[$ym]['debt'] = (string) array_reduce($parts, fn ($c, $v) => $c->plus($v), BigDecimal::zero());
            }

            // Planned recurring repayments: in the plan every month, and what is
            // not done yet in the projection of the current month.
            $flows = app(DebtScheduleService::class)->engineFlows($workspace, $startDate, $endDate, $today);
            foreach (['planned' => 'debt_planned', 'scheduled_actual' => 'debt_sched'] as $from => $to) {
                foreach ($flows[$from] as $ym => $total) {
                    $get($ym);
                    $months[$ym][$to] = $total;
                }
            }

            // Debts I owe with a due date: what is still to repay is expected by the
            // projection in the due month (an overdue one in the current month).
            // Money owed to me is not counted in advance (prudence). A debt with
            // planned repayments is followed by its schedule instead.
            $principal = Installed::debtPlans() ? 'p.amount - p.interest' : 'p.amount';
            $rows = DB::table('debts as d')
                ->where('d.workspace_id', $ws)->where('d.status', 'open')->where('d.direction', 'i_owe')->whereNotNull('d.due_date')
                ->whereNotIn('d.id', $flows['debt_ids'] ?: [0])
                ->selectRaw("d.due_date, d.amount - (SELECT COALESCE(SUM({$principal}), 0) FROM debt_payments p WHERE p.debt_id = d.id) as remaining")
                ->get();
            $due = [];
            foreach ($flows['due'] as $ym => $total) {
                $due[$ym] = BigDecimal::of($total);
            }
            foreach ($rows as $r) {
                $ym = max(substr((string) $r->due_date, 0, 7), $current);
                if ($ym > $end || BigDecimal::of((string) $r->remaining)->isLessThanOrEqualTo(0)) {
                    continue;
                }
                $due[$ym] = ($due[$ym] ?? BigDecimal::zero())->minus((string) $r->remaining);
            }
            foreach ($due as $ym => $total) {
                $get($ym);
                $months[$ym]['due'] = (string) $total->toScale(2);
            }
        }

        // Shared spaces: spending paid personally by a member did not leave the space's account.
        if ($workspace->type !== 'personal' && Installed::split()) {
            $rows = DB::table('transactions')
                ->where('workspace_id', $ws)->where('type', 'expense')->whereNull('deleted_at')->whereNotNull('paid_by')
                ->whereBetween('occurred_on', [$startDate, $endDate])
                ->groupBy(DB::raw("DATE_FORMAT(occurred_on, '%Y-%m')"))
                ->selectRaw("DATE_FORMAT(occurred_on, '%Y-%m') as ym, SUM(amount) as total")
                ->get();
            foreach ($rows as $r) {
                $get($r->ym);
                $months[$r->ym]['paid'] = Dec::normalize($r->total);
            }
        }

        // Savings circles (tontine, ristourne).
        foreach (app(CircleService::class)->engineFlows($workspace, $startDate, $endDate, $today) as $ym => $flow) {
            $get($ym);
            $months[$ym]['circle'] = $flow;
        }

        if (Installed::unpaid()) {
            $get($current);
            $first = $current.'-01';
            // Closed early, the month projects its real figures only: what was not paid
            // this month is owed next month like the older unpaid items.
            $closed = DB::table('month_closures')->where('workspace_id', $ws)->where('month', $first)->exists();
            $owed = Dec::sum(DB::table('plan_entries')->where('workspace_id', $ws)->where('kind', 'expense')
                ->whereNotNull('unpaid_at')->where(DueService::notSettled())->where('month', $closed ? '<=' : '<', $first));
            $due = BigDecimal::of($months[$current]['due'])->minus($owed);
            if (! $closed) {
                // Paid late for an earlier month: it does not hide this month's own bill.
                $late = DB::table('plan_entries as p')->join('transactions as t', 't.id', '=', 'p.settled_by')->join('categories as c', 'c.id', '=', 't.category_id')
                    ->where('p.workspace_id', $ws)->whereNull('t.deleted_at')->where('p.month', '<', $first)
                    ->whereBetween('t.occurred_on', [$first, Months::lastDay($current)])
                    ->groupBy(DB::raw('COALESCE(c.parent_id, c.id)'))->selectRaw('COALESCE(c.parent_id, c.id) as cat, SUM(t.amount) as total')->pluck('total', 'cat');
                // Skipped or dropped this month: planned, but nobody will pay it.
                $dropped = DB::table('plan_entries as p')->join('categories as c', 'c.id', '=', 'p.category_id')
                    ->where('p.workspace_id', $ws)->where('p.kind', 'expense')->where('p.status', 'cancelled')->where('p.month', $first)
                    ->groupBy(DB::raw('COALESCE(c.parent_id, c.id)'))->selectRaw('COALESCE(c.parent_id, c.id) as cat, SUM(p.amount) as total')->pluck('total', 'cat');
                foreach ($late->keys()->merge($dropped->keys())->unique() as $cat) {
                    $planned = BigDecimal::of($months[$current]['expense'][$cat]['planned'] ?? '0');
                    $actual = BigDecimal::of($months[$current]['expense'][$cat]['actual'] ?? '0');
                    $lateOf = BigDecimal::of(Dec::normalize($late[$cat] ?? '0'));
                    $expected = BigDecimal::max($planned->minus(Dec::normalize($dropped[$cat] ?? '0')), $actual->minus($lateOf))->plus($lateOf);
                    $due = $due->plus(BigDecimal::max($planned, $actual))->minus($expected);
                }
            }
            $months[$current]['due'] = (string) $due->toScale(2);
        }

        // Adjustments and closures.
        $rows = DB::table('balance_adjustments')->where('workspace_id', $ws)
            ->whereBetween('month', [$startDate, $endDate])
            ->groupBy('month')->selectRaw("DATE_FORMAT(month, '%Y-%m') as ym, SUM(amount) as total")->get();
        foreach ($rows as $r) {
            $get($r->ym);
            $months[$r->ym]['adj'] = Dec::normalize($r->total);
        }
        foreach (DB::table('month_closures')->where('workspace_id', $ws)->pluck('month') as $m) {
            $ym = substr((string) $m, 0, 7);
            $get($ym);
            $months[$ym]['closed'] = true;
        }

        $goalNames = DB::table('goals')->where('workspace_id', $ws)->pluck('name', 'id')->all();

        $inputs = [];
        foreach ($months as $ym => $m) {
            $expense = [];
            foreach ($m['expense'] as $cat => $v) {
                $meta = $labels[$cat] ?? ['name' => '', 'warn' => null, 'exceed' => null];
                $expense[(string) $cat] = new ExpenseLine(
                    key: (string) $cat,
                    planned: $v['planned'] ?? '0',
                    actual: $v['actual'] ?? '0',
                    label: $cat === self::UNCATEGORIZED ? __('planning.uncategorized') : $meta['name'],
                    warnPct: $meta['warn'],
                    exceedPct: $meta['exceed'],
                );
            }
            $savings = [];
            foreach ($m['savings'] as $goal => $v) {
                $savings[(string) $goal] = new SavingsLine((string) $goal, $v['planned'] ?? '0', $v['actual'] ?? '0', (string) ($goalNames[$goal] ?? ''), $v['withdrawn'] ?? '0');
            }
            $inputs[$ym] = new MonthInput($m['income'], $expense, $savings, $m['other'], $m['adj'], $m['closed'], $m['debt'], $m['due'], $m['debt_planned'], $m['debt_sched'], $m['paid'], $m['circle']['planned'] ?? '0', $m['circle']['actual'] ?? '0', $m['circle']['due'] ?? '0', $m['circle']['reserve'] ?? '0');
        }

        return new EngineInput(
            currency: $workspace->currency,
            openingBalance: Dec::normalize($workspace->opening_balance),
            startMonth: $start,
            endMonth: $end,
            currentMonth: $current,
            months: $inputs,
            warnPct: (int) $workspace->warn_pct,
            exceedPct: (int) $workspace->exceed_pct,
            today: $today->toDateString(),
            provisions: $this->provisions($workspace->id),
        );
    }

    /**
     * Categories with a yearly amount are provisioned monthly (sinking funds).
     * Only categories with a due month are yearly bills; an annual amount
     * without a due month stays an indication (it is planned month by month).
     *
     * @return array<string, ProvisionLine>
     */
    private function provisions(int $workspaceId): array
    {
        $out = [];
        foreach (DB::table('categories')->where('workspace_id', $workspaceId)->whereNull('parent_id')->whereNull('archived_at')
            ->where('annual_target', '>', 0)->whereNotNull('due_month')->get(array_merge(['id', 'name', 'system_key', 'annual_target', 'due_month', 'provision_from'], Installed::memberPeriods() ? ['provision_history'] : [])) as $c) {
            $out[(string) $c->id] = new ProvisionLine((string) $c->id, Dec::normalize($c->annual_target), (int) $c->due_month, Category::displayName($c->system_key, $c->name), $c->provision_from ? substr((string) $c->provision_from, 0, 7) : null, (array) json_decode((string) ($c->provision_history ?? ''), true));
        }

        return $out;
    }

    /**
     * @return array<int|string, array{name: string, warn: int|null, exceed: int|null}>
     */
    private function categoryMeta(int $workspaceId): array
    {
        $meta = [];
        foreach (DB::table('categories')->where('workspace_id', $workspaceId)->get(['id', 'name', 'system_key', 'warn_pct', 'exceed_pct']) as $c) {
            $meta[$c->id] = ['name' => Category::displayName($c->system_key, $c->name), 'warn' => $c->warn_pct, 'exceed' => $c->exceed_pct];
        }

        return $meta;
    }
}
