<?php

namespace App\Modules\Insights\Services;

use App\Modules\Debts\Services\DebtService;
use App\Modules\Engine\Settlement;
use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Household\Services\MonthSettlementService;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Support\GaugeImage;
use App\Modules\Insights\Support\PdfIdentity;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Platform\BrandAssets;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Wealth\Models\Reconciliation;
use App\Modules\Wealth\Services\WealthService;
use App\Modules\Workspaces\Models\Workspace;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The month-end recap ("statement of the month"): opening balance, money in,
 * money out, closing balance, the plan next to it, and the details of the
 * PDF (categories, members, previous month, debts, net worth, goals,
 * household settlement). Every amount comes from the engine (LedgerReader)
 * or from the services the app pages use, so the recap and the app agree.
 *
 * Nothing here identifies a bank: figures, categories and names only.
 */
class MonthRecapService
{
    public function __construct(
        private LedgerReader $reader,
        private ReportService $reports,
        private GoalService $goals,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function build(Workspace $workspace, string $ym): array
    {
        // Outside a request (queued mail) some services read the current
        // space: run as this space so they see the right data.
        return app(CurrentWorkspace::class)->runAs($workspace, fn () => $this->compute($workspace, $ym));
    }

    /**
     * @return array<string, mixed>
     */
    private function compute(Workspace $workspace, string $ym): array
    {
        $cur = $workspace->currency;
        $result = $this->reader->result($workspace, max($ym, now()->format('Y-m')));
        $row = $result->month($ym);
        $prevYm = Months::add($ym, -1);
        $previous = $prevYm >= $workspace->startMonth()->format('Y-m') && $result->has($prevYm) ? $result->month($prevYm) : null;

        // Statement: opening + in − out − set aside ± other = closing. "Other"
        // is what makes the lines add up exactly to the engine's closing
        // balance; its parts (adjustments, debts, circles, spending paid by a
        // member) are listed so a single big line is never a mystery.
        $statement = $this->statement($row->actualOpening, $row->actualIncome, $row->actualExpenses, $row->actualSavings, $row->actualClosing, $cur);
        $statement['other_parts'] = $this->otherParts($row, $statement['other'], $cur);

        // Plan against actual, month only (never the cumulated history), on a
        // cash basis: the plan sets money aside for yearly bills (provisions)
        // that the actual figures keep in the balance, so they are taken out
        // of the comparison and shown on their own line.
        $provisions = M::of($row->plannedProvisions, $cur)->minus(M::of($row->provisionRelease, $cur));
        $plannedResultCash = M::of($row->plannedResult, $cur)->plus($provisions);
        $plannedOther = $plannedResultCash->minus(M::of($row->plannedIncome, $cur))->plus(M::of($row->plannedExpenses, $cur))->plus(M::of($row->plannedSavings, $cur));
        $gap = fn (string $a, string $b) => M::str(M::of($a, $cur)->minus(M::of($b, $cur)));
        $plan = [
            // gap: positive = better than planned.
            'income' => ['planned' => $row->plannedIncome, 'actual' => $row->actualIncome, 'gap' => $gap($row->actualIncome, $row->plannedIncome)],
            'expenses' => ['planned' => $row->plannedExpenses, 'actual' => $row->actualExpenses, 'gap' => $gap($row->plannedExpenses, $row->actualExpenses)],
            'savings' => ['planned' => $row->plannedSavings, 'actual' => $row->actualSavings, 'gap' => $gap($row->actualSavings, $row->plannedSavings)],
            // Not judged: repaying a debt early is not "worse".
            'other' => ['planned' => M::str($plannedOther), 'actual' => $statement['other'], 'gap' => null],
            'result' => ['planned' => M::str($plannedResultCash), 'actual' => $row->actualResult, 'gap' => $gap($row->actualResult, M::str($plannedResultCash))],
        ];

        $categories = collect($row->categories)
            ->filter(fn ($c) => ! M::of($c->planned, $cur)->isZero() || ! M::of($c->actual, $cur)->isZero())
            ->sortByDesc(fn ($c) => M::of($c->actual, $cur)->getMinorAmount()->toInt())
            ->values();
        $over = $categories->filter(fn ($c) => in_array($c->status, ['exceeded', 'unplanned'], true))->values();

        $closure = MonthClosure::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereDate('month', $ym.'-01')->first();

        return [
            'workspace' => $workspace,
            // Who the statement is for, as on a bank statement.
            'people' => $workspace->users()->orderBy('workspace_members.joined_at')->pluck('users.name')
                ->reject(fn ($n) => str_starts_with((string) $n, 'erased-'))->values()->all(),
            'month' => $ym,
            'currency' => $cur,
            'as_of' => CarbonImmutable::today(),
            'closed' => $closure !== null,
            'closed_at' => $closure?->closed_at,
            'closed_by' => $closure?->closed_by ? User::query()->whereKey($closure->closed_by)->value('name') : null,
            'row' => $row,
            'statement' => $statement,
            'plan' => $plan,
            'provisions' => $row->plannedProvisions,
            'provision_release' => $row->provisionRelease,
            'reserve' => $this->reserve($workspace, $result, $ym, $cur),
            'variance' => $plan['result']['gap'],
            'savings_rate' => PlannerInsights::savingsRate($row->plannedSavings, $row->plannedIncome, $row->actualSavings, $row->actualIncome, $cur),
            'categories' => $categories,
            'over' => $over,
            'members' => $workspace->type === 'personal' ? [] : $this->reports->byMember($workspace, $ym, $ym),
            'previous' => $previous ? [
                'month' => $prevYm,
                'income' => $previous->actualIncome,
                'expenses' => $previous->actualExpenses,
                'savings' => $previous->actualSavings,
                'result' => $previous->actualResult,
                'closing' => $previous->actualClosing,
            ] : null,
            // Up to six months ending with this one, for the trend chart.
            'trend' => collect(range(5, 0))->map(fn ($i) => Months::add($ym, -$i))
                ->filter(fn ($m) => $m >= $workspace->startMonth()->format('Y-m') && $result->has($m))
                ->map(fn ($m) => ['month' => $m, 'income' => $result->month($m)->actualIncome, 'expenses' => $result->month($m)->actualExpenses, 'closing' => $result->month($m)->actualClosing])
                ->values()->all(),
            'reconciliation' => $this->reconciliation($workspace, $ym),
            'debts' => $this->debts($workspace),
            'net_worth' => $this->netWorth($workspace, $ym),
            'goals' => $this->goals($workspace),
            'emergency' => $this->emergency($workspace, $result, $ym),
            'settlement' => $this->settlement($workspace, $ym),
        ];
    }

    /**
     * @return array{opening: string, income: string, expenses: string, savings: string, other: string, closing: string, result: string}
     */
    private function statement(string $opening, string $income, string $expenses, string $savings, string $closing, string $cur): array
    {
        $other = M::of($closing, $cur)->minus(M::of($opening, $cur))->minus(M::of($income, $cur))
            ->plus(M::of($expenses, $cur))->plus(M::of($savings, $cur));

        return [
            'opening' => $opening,
            'income' => $income,
            'expenses' => $expenses,
            'savings' => $savings,
            'other' => M::str($other),
            'closing' => $closing,
            'result' => M::str(M::of($closing, $cur)->minus(M::of($opening, $cur))),
        ];
    }

    /**
     * Money to keep for the yearly bills not paid yet, at the end of the
     * month: the reserve each bill has built up so far (what was really paid
     * for it in the cycle taken off).
     */
    private function reserve(Workspace $workspace, $result, string $ym, string $cur): string
    {
        $total = M::zero($cur);
        foreach (app(PlannerInsights::class)->sinkingFunds($workspace, CarbonImmutable::parse($ym.'-01'), $result) as $fund) {
            $amount = M::of($fund['actual_reserve'] ?? $fund['reserve'], $cur);
            if ($amount->isPositive()) {
                $total = $total->plus($amount);
            }
        }

        return M::str($total);
    }

    /**
     * The parts of "other movements" (zero parts left out).
     *
     * @return array<string, string> translation key => signed amount
     */
    private function otherParts($row, string $other, string $cur): array
    {
        $parts = [
            'adjustments' => $row->adjustments,
            'debts' => $row->debtFlows,
            'circles' => $row->circleActual,
            'member_paid' => $row->memberPaid,
        ];
        $rest = M::of($other, $cur);
        foreach ($parts as $amount) {
            $rest = $rest->minus(M::of($amount, $cur));
        }
        $parts['misc'] = M::str($rest);

        return array_filter($parts, fn ($a) => ! M::of($a, $cur)->isZero());
    }

    /**
     * The last check of the app balance against the bank, up to this month.
     *
     * @return array{on: CarbonImmutable, month: string, difference: string}|null
     */
    private function reconciliation(Workspace $workspace, string $ym): ?array
    {
        if (! Installed::reconciliation()) {
            return null;
        }
        $rec = Reconciliation::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)
            ->whereDate('month', '<=', $ym.'-01')->latest('month')->latest('id')->first();

        return $rec ? ['on' => $rec->reconciled_on, 'month' => $rec->month->format('Y-m'), 'difference' => (string) $rec->difference] : null;
    }

    /**
     * Open debts as of today, both directions.
     *
     * @return array{totals: array<string, mixed>, open: list<array<string, mixed>>}|null
     */
    private function debts(Workspace $workspace): ?array
    {
        if (! DebtService::installed()) {
            return null;
        }
        $svc = app(DebtService::class);
        $summaries = $svc->summaries($workspace);
        $open = $summaries->filter(fn ($s) => in_array($s['state'], ['open', 'overdue'], true))->values();
        if ($open->isEmpty()) {
            return null;
        }

        return [
            'totals' => $svc->totals($workspace, $summaries),
            'open' => $open->map(fn ($s) => [
                'name' => (string) $s['debt']->person_name,
                'i_owe' => $s['debt']->iOwe(),
                'remaining' => $s['remaining'],
                'due' => $s['debt']->due_date?->toImmutable(),
                'overdue' => $s['overdue'],
            ])->all(),
        ];
    }

    /**
     * Net worth at the end of the month and one month earlier.
     *
     * @return array{now: array<string, string>, before: ?array<string, string>}|null
     */
    private function netWorth(Workspace $workspace, string $ym): ?array
    {
        if (! Installed::netWorth() || ! DB::table('asset_values')->where('workspace_id', $workspace->id)->exists()) {
            return null;
        }
        $prev = Months::add($ym, -1);
        $rows = app(WealthService::class)->history($workspace, $prev, $ym);

        // Values are typed by hand: say how old the latest one is.
        $last = DB::table('asset_values')->where('workspace_id', $workspace->id)->where('month', '<=', $ym.'-01')->max('month');

        return isset($rows[$ym]) ? ['now' => $rows[$ym], 'before' => $rows[$prev] ?? null, 'last_value' => $last ? substr((string) $last, 0, 7) : null] : null;
    }

    /**
     * @return list<array{name: string, saved: string, target: string, progress: string, reached: bool}>
     */
    private function goals(Workspace $workspace): array
    {
        return $this->goals->summaries($workspace)->map(fn ($g) => [
            'name' => (string) $g['goal']->name,
            'saved' => $g['math']['saved'],
            'target' => $g['math']['target'],
            'progress' => $g['math']['progress_pct'],
            'reached' => (bool) $g['math']['reached'],
            'no_target' => (bool) ($g['math']['no_target'] ?? false),
        ])->all();
    }

    /**
     * Months of essential spending the emergency fund covers.
     *
     * @return array{saved: string, months: ?string, target_months: int}|null
     */
    private function emergency(Workspace $workspace, $result, string $ym): ?array
    {
        $e = app(PlannerInsights::class)->emergencyCoverage($workspace, $result, $ym);

        return $e ? ['saved' => $e['saved'], 'months' => $e['months'], 'target_months' => $e['target_months']] : null;
    }

    /**
     * The household settlement of the month, when it was closed with one.
     *
     * @return array<string, mixed>|null
     */
    private function settlement(Workspace $workspace, string $ym): ?array
    {
        if (! Installed::settlement()) {
            return null;
        }
        $svc = app(MonthSettlementService::class);
        if (! $svc->closedMonth($workspace, $ym)) {
            return null;
        }
        $report = $svc->report($workspace, $ym);
        $r = $report['result'] ?? null;
        if (! $r) {
            return null;
        }

        // The same sentences as the settlement page.
        $names = $report['names'] ?? [];
        $goalNames = $report['goal_names'] ?? [];
        $party = fn (string $k) => $k === Settlement::JOINT
            ? __('household.settlement.joint')
            : (str_starts_with($k, 'goal:') ? __('household.settlement.goal_party', ['name' => $goalNames[$k] ?? '?']) : ($names[$k] ?? '?'));
        $money = fn ($a) => Format::money($a, $workspace->currency);

        $lines = [];
        foreach ($r['transfers'] as $t) {
            $lines[] = match (true) {
                $t['to'] === Settlement::JOINT => __('household.settlement.transfer_to_joint', ['from' => $party($t['from']), 'amount' => $money($t['amount'])]),
                $t['from'] === Settlement::JOINT => __('household.settlement.transfer_from_joint', ['to' => $party($t['to']), 'amount' => $money($t['amount'])]),
                default => __('household.settlement.transfer', ['from' => $party($t['from']), 'to' => $party($t['to']), 'amount' => $money($t['amount'])]),
            };
        }
        if ($lines === []) {
            $lines[] = __('household.settlement.no_transfer');
        }
        $lines[] = Settlement::cents($r['totals']['result']) >= 0
            ? __('household.settlement.month_surplus', ['amount' => $money($r['totals']['result'])])
            : __('household.settlement.month_deficit', ['amount' => $money(ltrim($r['totals']['result'], '-'))]);
        foreach ($r['members'] as $k => $m) {
            if (Settlement::cents((string) $m['owed_after']) !== 0) {
                $lines[] = __('household.settlement.family_owes', ['name' => $names[$k] ?? '?', 'amount' => $money($m['owed_after'])]);
            }
        }

        return [
            'lines' => $lines,
            'has_transfers' => $r['transfers'] !== [],
            'settled' => (bool) $report['settlement']?->settled_at,
        ];
    }

    public function filename(Workspace $workspace, string $ym): string
    {
        return __('recap.pdf.filename', ['month' => $ym]).'.pdf';
    }

    /**
     * The detailed PDF, in the current language.
     */
    public function pdf(array $recap): string
    {
        $pdf = Pdf::loadView('reports.month-recap', ['r' => $recap, 'd' => $this->dashboard($recap), 'logo' => self::logo(), 'fonts' => self::fonts()])
            ->setPaper('a4', 'portrait')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'isFontSubsettingEnabled' => true]);

        PdfIdentity::render($pdf);

        // "Page 1 of 2" at the right of the footer (CSS cannot count pages here).
        $canvas = $pdf->getDomPDF()->getCanvas();
        $metrics = $pdf->getDomPDF()->getFontMetrics();
        $font = $metrics->getFont('Inter') ?? $metrics->getFont('DejaVu Sans');
        $count = $canvas->get_page_count();
        $text = __('recap.pdf.page').' {PAGE_NUM} '.__('recap.pdf.of').' {PAGE_COUNT}';
        $width = $metrics->getTextWidth(str_replace(['{PAGE_NUM}', '{PAGE_COUNT}'], $count, $text), $font, 5.6);
        $canvas->page_text($canvas->get_width() - 30 - $width, $canvas->get_height() - 22.5, $text, $font, 5.6, [0.42, 0.46, 0.5]);

        return $pdf->output();
    }

    /**
     * First page of the PDF: a few plain sentences, three gauges, the
     * biggest spending and what needs attention.
     *
     * @return array{summary: list<string>, gauges: list<array>, top: list<array>, alerts: list<string>, facts: list<array>, goals: list<array>}
     */
    public function dashboard(array $recap): array
    {
        $cur = $recap['currency'];
        $row = $recap['row'];
        $plan = $recap['plan'];
        $s = $recap['statement'];
        $money = fn ($a) => Format::money(ltrim((string) $a, '-'), $cur);
        $c = fn ($a) => Settlement::cents($a);
        $pct = fn ($actual, $planned) => $c($planned) > 0 ? max(0, (int) round($c($actual) * 100 / $c($planned))) : 0;

        $summary = [];
        $summary[] = $c($row->actualResult) >= 0
            ? __('recap.mail.result_positive', ['amount' => $money($row->actualResult), 'planned' => Format::money($plan['result']['planned'], $cur, signed: true)])
            : __('recap.mail.result_negative', ['amount' => $money($row->actualResult), 'planned' => Format::money($plan['result']['planned'], $cur, signed: true)]);
        if ($c($row->plannedIncome) > 0) {
            $g = $c($plan['income']['gap']);
            $summary[] = match (true) {
                $g < 0 => __('recap.pdf.sum.income_short', ['amount' => $money($plan['income']['gap'])]),
                $g > 0 => __('recap.pdf.sum.income_more', ['amount' => $money($plan['income']['gap'])]),
                default => __('recap.pdf.sum.income_ok', ['amount' => $money($s['income'])]),
            };
        }
        $g = $c($plan['expenses']['gap']);
        $summary[] = match (true) {
            $g < 0 => __('recap.pdf.sum.spend_over', ['amount' => $money($plan['expenses']['gap'])]),
            $g > 0 => __('recap.pdf.sum.spend_under', ['amount' => $money($plan['expenses']['gap'])]),
            default => __('recap.pdf.sum.spend_exact'),
        };
        if ($c($row->plannedSavings) > 0) {
            $summary[] = $c($plan['savings']['gap']) < 0
                ? __('recap.pdf.sum.savings_short', ['actual' => $money($row->actualSavings), 'planned' => $money($row->plannedSavings)])
                : __('recap.pdf.sum.savings_ok', ['actual' => $money($row->actualSavings)]);
        }
        if ($recap['previous']) {
            $delta = M::str(M::of($row->actualExpenses, $cur)->minus(M::of($recap['previous']['expenses'], $cur)));
            $diff = $c($delta);
            $month = Format::month(CarbonImmutable::parse($recap['previous']['month'].'-01'));
            if ($diff !== 0) {
                $summary[] = __($diff > 0 ? 'recap.pdf.sum.vs_previous_up' : 'recap.pdf.sum.vs_previous_down', ['month' => $month, 'amount' => $money($delta)]);
            }
        }

        $tone = fn (bool $bad, bool $warn = false) => $bad ? '#E5534B' : ($warn ? '#E8B04A' : '#39B982');
        $gauges = [];
        if ($c($row->plannedIncome) > 0) {
            $gauges[] = ['label' => __('recap.mail.gauge_income'), 'pct' => $pct($s['income'], $row->plannedIncome), 'color' => $tone(false, $c($plan['income']['gap']) < 0),
                'text' => __('recap.mail.gauge_of', ['actual' => $money($s['income']), 'planned' => $money($row->plannedIncome)])];
        }
        if ($c($row->plannedExpenses) > 0) {
            $used = $pct($s['expenses'], $row->plannedExpenses);
            $gauges[] = ['label' => __('recap.mail.gauge_budget'), 'pct' => $used, 'color' => $tone($c($plan['expenses']['gap']) < 0, $used >= 90),
                'text' => __('recap.mail.gauge_of', ['actual' => $money($s['expenses']), 'planned' => $money($row->plannedExpenses)])];
        }
        if ($c($row->plannedSavings) > 0) {
            $gauges[] = ['label' => __('recap.mail.gauge_savings'), 'pct' => $pct($row->actualSavings, $row->plannedSavings), 'color' => $tone(false, $c($plan['savings']['gap']) < 0),
                'text' => __('recap.mail.gauge_of', ['actual' => $money($row->actualSavings), 'planned' => $money($row->plannedSavings)])];
        }
        $gauges = array_map(fn ($g) => $g + ['src' => GaugeImage::available() ? 'data:image/png;base64,'.base64_encode(GaugeImage::png($g['pct'], $g['color'])) : null], $gauges);

        $max = max(1, (int) $recap['categories']->max(fn ($x) => $c($x->actual)));
        $top = $recap['categories']->filter(fn ($x) => $c($x->actual) > 0)->take(6)->map(fn ($x) => [
            'label' => $x->label,
            'amount' => Format::money($x->actual, $cur),
            'width' => max(2, (int) round($c($x->actual) * 100 / $max)),
            'color' => in_array($x->status, ['exceeded', 'unplanned'], true) ? '#E5534B' : ($x->status === 'warning' ? '#E8B04A' : '#39B982'),
        ])->values()->all();

        $alerts = [];
        foreach ($recap['over'] as $x) {
            $alerts[] = $x->status === 'unplanned'
                ? __('recap.pdf.alert.unplanned', ['name' => $x->label, 'amount' => $money($x->actual)])
                : __('recap.pdf.alert.over', ['name' => $x->label, 'amount' => $money($x->remaining)]);
        }
        if ($c($row->plannedSavings) > 0 && $c($plan['savings']['gap']) < 0) {
            $alerts[] = __('recap.pdf.alert.savings', ['amount' => $money($plan['savings']['gap'])]);
        }
        foreach ($recap['debts']['open'] ?? [] as $debt) {
            if ($debt['overdue']) {
                $alerts[] = __('recap.pdf.alert.debt', ['name' => $debt['name'], 'amount' => $money($debt['remaining'])]);
            }
        }
        if ($c($s['closing']) < 0) {
            $alerts[] = __('recap.pdf.alert.negative');
        }

        // Side column: key figures and goals.
        $facts = [];
        if ($recap['savings_rate']['actual'] !== null) {
            $facts[] = ['label' => __('recap.pdf.fact.savings_rate'), 'value' => Format::percent($recap['savings_rate']['actual']),
                'sub' => $recap['savings_rate']['planned'] !== null ? __('recap.pdf.fact.planned', ['value' => Format::percent($recap['savings_rate']['planned'])]) : null, 'neg' => false];
        }
        $facts[] = ['label' => __('recap.pdf.fact.month_change'), 'value' => Format::money($s['result'], $cur, signed: true), 'sub' => null, 'neg' => $c($s['result']) < 0];
        if ($recap['previous']) {
            $delta = M::str(M::of($row->actualExpenses, $cur)->minus(M::of($recap['previous']['expenses'], $cur)));
            $facts[] = ['label' => __('recap.pdf.fact.vs_previous', ['month' => Format::month(CarbonImmutable::parse($recap['previous']['month'].'-01'), true)]),
                'value' => Format::money($delta, $cur, signed: true), 'sub' => __('recap.pdf.fact.spending'), 'neg' => $c($delta) > 0];
        }
        if ($c($recap['reserve']) > 0) {
            $facts[] = ['label' => __('recap.pdf.fact.reserve'), 'value' => Format::money($recap['reserve'], $cur), 'sub' => null, 'neg' => false];
        }
        if ($recap['net_worth']) {
            $facts[] = ['label' => __('recap.pdf.fact.net_worth'), 'value' => Format::money($recap['net_worth']['now']['net'], $cur), 'sub' => null, 'neg' => $c($recap['net_worth']['now']['net']) < 0];
        }
        if ($recap['emergency'] && $recap['emergency']['months'] !== null) {
            $facts[] = ['label' => __('recap.pdf.fact.emergency'), 'value' => __('recap.pdf.fact.months', ['months' => $recap['emergency']['months']]),
                'sub' => __('recap.pdf.fact.target_months', ['months' => $recap['emergency']['target_months']]), 'neg' => false];
        }
        if ($recap['debts'] && $c($recap['debts']['totals']['i_owe']) > 0) {
            $facts[] = ['label' => __('recap.pdf.fact.debts'), 'value' => Format::money($recap['debts']['totals']['i_owe'], $cur), 'sub' => null, 'neg' => false];
        }
        $goals = collect($recap['goals'])->reject(fn ($g) => $g['no_target'])->take(3)->map(fn ($g) => [
            'name' => $g['name'],
            'pct' => (int) round((float) $g['progress']),
            'text' => __('recap.mail.gauge_of', ['actual' => Format::money($g['saved'], $cur), 'planned' => Format::money($g['target'], $cur)]),
        ])->values()->all();

        // Income and spending over the last months, as paired bars.
        $trend = [];
        if (count($recap['trend'] ?? []) >= 2) {
            $peak = max(1, ...array_map(fn ($t) => max($c($t['income']), $c($t['expenses'])), $recap['trend']));
            foreach ($recap['trend'] as $t) {
                $trend[] = [
                    'month' => Format::month(CarbonImmutable::parse($t['month'].'-01'), true),
                    'current' => $t['month'] === $recap['month'],
                    'income' => (int) round(max(0, $c($t['income'])) * 100 / $peak),
                    'expenses' => (int) round(max(0, $c($t['expenses'])) * 100 / $peak),
                    'income_label' => Format::money($t['income'], $cur, whole: true),
                    'expenses_label' => Format::money($t['expenses'], $cur, whole: true),
                ];
            }
        }

        return ['summary' => $summary, 'gauges' => $gauges, 'top' => $top, 'alerts' => $alerts, 'facts' => $facts, 'goals' => $goals, 'trend' => $trend];
    }

    /**
     * The app's typeface (Inter) when the font cache can be written; the PDF
     * falls back to the built-in DejaVu otherwise rather than failing.
     */
    public static function fonts(): ?string
    {
        $cache = storage_path('fonts');
        if (! is_dir($cache)) {
            @mkdir($cache, 0775, true);
        }

        return is_dir($cache) && is_writable($cache) && is_file(resource_path('fonts/Inter-400.ttf')) ? resource_path('fonts') : null;
    }

    /**
     * The brand icon as a data: URI (the PDF loads nothing from the network).
     */
    private static function logo(): ?string
    {
        $custom = BrandAssets::DIR.'/icon-192.png';
        $png = settings()->has('brand.icon') && Storage::disk('local')->exists($custom)
            ? Storage::disk('local')->get($custom)
            : @file_get_contents(public_path('icons/icon-192.png'));

        return $png ? 'data:image/png;base64,'.base64_encode($png) : null;
    }

    /**
     * Whether the month can have a recap: started, not in the future.
     */
    public static function available(Workspace $workspace, string $ym): bool
    {
        return $ym >= $workspace->startMonth()->format('Y-m') && $ym <= CarbonImmutable::now()->format('Y-m');
    }
}
