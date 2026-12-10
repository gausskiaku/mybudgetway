<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Engine\Support\Months;
use App\Modules\Insights\Services\ExportService;
use App\Modules\Insights\Services\MonthRecapService;
use App\Modules\Insights\Services\ReportService;
use App\Modules\Shared\Audit\SecurityLogger;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports, private ExportService $exports) {}

    public function show(Request $request, Workspace $workspace): View
    {
        $this->authorize('viewReports', $workspace);
        [$from, $to] = $this->range($request, $workspace);
        $report = $this->reports->build($workspace, $from, $to);

        $rows = $report['rows'];
        $labels = array_map(fn ($r) => Format::month($r->month.'-01', true), $rows);

        return view('reports.show', [
            'workspace' => $workspace,
            'report' => $report,
            'from' => $from,
            'to' => $to,
            'flowChart' => [
                'type' => 'bar',
                'currency' => $workspace->currency,
                'labels' => $labels,
                'datasets' => [
                    ['label' => __('finance.actual_income'), 'data' => array_map(fn ($r) => $r->actualIncome, $rows), 'color' => 'actual'],
                    ['label' => __('finance.actual_expenses'), 'data' => array_map(fn ($r) => $r->actualExpenses, $rows), 'color' => 'warning'],
                    ['label' => __('finance.planned_expenses'), 'data' => array_map(fn ($r) => $r->plannedExpenses, $rows), 'color' => 'planned', 'type' => 'line', 'dash' => 'dashed'],
                ],
            ],
            'balanceChart' => [
                'type' => 'line',
                'currency' => $workspace->currency,
                'labels' => $labels,
                'datasets' => [
                    ['label' => __('finance.planned'), 'data' => array_map(fn ($r) => $r->plannedClosing, $rows), 'color' => 'planned', 'dash' => 'dashed'],
                    ['label' => __('finance.actual'), 'data' => array_map(fn ($r) => $r->isFuture() ? null : $r->actualClosing, $rows), 'color' => 'actual'],
                    ['label' => __('finance.projected'), 'data' => array_map(fn ($r) => $r->isPast() ? null : $r->projectedClosing, $rows), 'color' => 'projected', 'dash' => 'dotted', 'fillBelowZero' => true],
                ],
            ],
            'categoryChart' => [
                'type' => 'doughnut',
                'currency' => $workspace->currency,
                'legend' => false,
                'labels' => $report['categories']->pluck('label')->all(),
                'values' => $report['categories']->pluck('actual')->all(),
                'colors' => ['#39B982', '#5B9BD5', '#E8B04A', '#C678DD', '#56B6C2', '#D19A66', '#E5534B', '#9FE3C4', '#7CB342', '#8C969E'],
            ],
        ]);
    }

    public function export(Request $request, Workspace $workspace, string $format): Response
    {
        $this->authorize('viewReports', $workspace);
        abort_unless(in_array($format, ['csv', 'xlsx', 'pdf'], true), 404);
        [$from, $to] = $this->range($request, $workspace);

        SecurityLogger::audit('export.'.$format, null, ['period'], $workspace->id);

        return match ($format) {
            'csv' => $this->exports->csv($workspace, $from, $to, $request->query('type') === 'summary' ? 'summary' : 'transactions'),
            'xlsx' => $this->exports->xlsx($workspace, $from, $to),
            'pdf' => $this->exports->pdf($workspace, $from, $to),
        };
    }

    /**
     * The month-end recap PDF (the same one the closing email attaches).
     */
    public function monthRecap(Workspace $workspace, string $month, MonthRecapService $recaps): Response
    {
        $this->authorize('viewReports', $workspace);
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1 && MonthRecapService::available($workspace, $month), 404);

        SecurityLogger::audit('export.month_recap', null, ['month'], $workspace->id);

        return response($recaps->pdf($recaps->build($workspace, $month)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$recaps->filename($workspace, $month).'"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(Request $request, Workspace $workspace): array
    {
        $start = $workspace->startMonth()->format('Y-m');
        $valid = fn ($m) => is_string($m) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m);

        if ($valid($request->query('from')) && $valid($request->query('to'))) {
            $from = max($start, $request->query('from'));
            $to = max($from, $request->query('to'));

            return [$from, min($to, Months::add($from, 35))];
        }

        $year = (int) $request->query('year', now()->year);
        $year = max((int) substr($start, 0, 4), min($year, now()->year + 5));

        return [max($start, sprintf('%04d-01', $year)), sprintf('%04d-12', $year)];
    }
}
