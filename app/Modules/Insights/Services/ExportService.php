<?php

namespace App\Modules\Insights\Services;

use App\Modules\Insights\Support\PdfIdentity;
use App\Modules\Workspaces\Models\Workspace;
use Barryvdh\DomPDF\Facade\Pdf;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV, Excel and PDF exports of the user's own data. Amounts are written
 * as exact decimal strings; text cells are protected against formula
 * injection.
 */
class ExportService
{
    public function __construct(private ReportService $reports) {}

    /**
     * Neutralises spreadsheet formulas in user-provided text.
     */
    public static function safe(?string $value): string
    {
        $value = (string) $value;

        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    public function filename(Workspace $workspace, string $from, string $to, string $ext): string
    {
        return 'mybudgetway-'.$from.'-'.$to.'.'.$ext;
    }

    public function csv(Workspace $workspace, string $from, string $to, string $type): StreamedResponse
    {
        $report = $type === 'summary' ? $this->reports->build($workspace, $from, $to) : null;
        $rows = $type === 'summary' ? null : $this->reports->transactions($workspace, $from, $to);

        return response()->streamDownload(function () use ($report, $rows, $type) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so spreadsheet apps read accents correctly

            if ($type === 'summary') {
                fputcsv($out, $this->summaryHeader());
                foreach ($report['rows'] as $r) {
                    fputcsv($out, $this->summaryLine($r));
                }
            } else {
                fputcsv($out, [__('reports.columns.date'), __('reports.columns.type'), __('reports.columns.amount'), __('reports.columns.category'), __('reports.columns.member'), __('reports.columns.description'), __('reports.columns.merchant'), __('reports.columns.payment_method')]);
                foreach ($rows as $t) {
                    fputcsv($out, [
                        $t->occurred_on, __('ledger.'.$t->type), $t->amount, self::safe($t->category), self::safe($t->member ?? __('finance.shared')),
                        self::safe($t->description), self::safe($t->merchant), $t->payment_method ? __('ledger.payment_methods.'.$t->payment_method) : '',
                    ]);
                }
            }
            fclose($out);
        }, $this->filename($workspace, $from, $to, $type === 'summary' ? 'summary.csv' : 'csv'), [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function xlsx(Workspace $workspace, string $from, string $to): StreamedResponse
    {
        $report = $this->reports->build($workspace, $from, $to);
        $book = new Spreadsheet;
        $book->getProperties()->setCreator(brand_name())->setTitle(__('reports.title'));

        // Summary by month
        $sheet = $book->getActiveSheet();
        $sheet->setTitle(mb_substr(__('reports.sheets.summary'), 0, 31));
        $sheet->fromArray($this->summaryHeader(), null, 'A1');
        $line = 2;
        foreach ($report['rows'] as $r) {
            $this->writeRow($sheet, $line++, $this->summaryLine($r), numericFrom: 1);
        }

        // Categories
        $sheet = $book->createSheet()->setTitle(mb_substr(__('reports.sheets.categories'), 0, 31));
        $sheet->fromArray([__('reports.columns.category'), __('finance.planned'), __('finance.actual'), __('finance.remaining'), __('reports.columns.used_pct'), __('reports.columns.status')], null, 'A1');
        $line = 2;
        foreach ($report['categories'] as $c) {
            $this->writeRow($sheet, $line++, [self::safe($c->label), $c->planned, $c->actual, $c->remaining, $c->usedPct ?? '', __('finance.status.'.$c->status)], numericFrom: 1, numericTo: 4);
        }

        // Members
        $sheet = $book->createSheet()->setTitle(mb_substr(__('reports.sheets.members'), 0, 31));
        $sheet->fromArray([__('reports.columns.member'), __('finance.actual_expenses'), __('finance.actual_income')], null, 'A1');
        $line = 2;
        foreach ($report['members'] as $m) {
            $this->writeRow($sheet, $line++, [self::safe($m['member']), $m['expenses'], $m['income']], numericFrom: 1);
        }

        // Transactions
        $sheet = $book->createSheet()->setTitle(mb_substr(__('reports.sheets.transactions'), 0, 31));
        $sheet->fromArray([__('reports.columns.date'), __('reports.columns.type'), __('reports.columns.amount'), __('reports.columns.category'), __('reports.columns.member'), __('reports.columns.description'), __('reports.columns.merchant')], null, 'A1');
        $line = 2;
        foreach ($this->reports->transactions($workspace, $from, $to) as $t) {
            $this->writeRow($sheet, $line++, [$t->occurred_on, __('ledger.'.$t->type), $t->amount, self::safe($t->category), self::safe($t->member ?? __('finance.shared')), self::safe($t->description), self::safe($t->merchant)], numericFrom: 2, numericTo: 2);
        }

        $book->setActiveSheetIndex(0);

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $this->filename($workspace, $from, $to, 'xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function pdf(Workspace $workspace, string $from, string $to): Response
    {
        $report = $this->reports->build($workspace, $from, $to);

        $pdf = Pdf::loadView('reports.pdf', ['workspace' => $workspace, 'report' => $report])
            ->setPaper('a4', 'landscape')
            ->setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'isFontSubsettingEnabled' => true]);

        return PdfIdentity::render($pdf)->download($this->filename($workspace, $from, $to, 'pdf'));
    }

    /**
     * @return list<string>
     */
    private function summaryHeader(): array
    {
        return [
            __('reports.columns.month'), __('finance.planned_income'), __('finance.actual_income'),
            __('finance.planned_expenses'), __('finance.actual_expenses'), __('finance.planned_savings'), __('finance.actual_savings'),
            __('finance.adjustments'), __('planning.planned_result'), __('reports.columns.actual_result'),
            __('finance.planned_balance'), __('finance.actual_balance'), __('finance.projected_balance'),
            __('finance.debts'),
        ];
    }

    /**
     * @return list<string>
     */
    private function summaryLine(object $r): array
    {
        return [
            $r->month, $r->plannedIncome, $r->actualIncome, $r->plannedExpenses, $r->actualExpenses,
            $r->plannedSavings, $r->actualSavings, $r->adjustments, $r->plannedResult, $r->actualResult,
            $r->plannedClosing, $r->actualClosing, $r->projectedClosing,
            $r->debtFlows,
        ];
    }

    /**
     * Writes a row; columns in [numericFrom, numericTo] are numeric cells
     * set from the exact decimal string (no float conversion in PHP).
     */
    private function writeRow($sheet, int $line, array $values, int $numericFrom = 99, ?int $numericTo = null): void
    {
        $numericTo ??= count($values) - 1;
        foreach (array_values($values) as $i => $value) {
            $cell = Coordinate::stringFromColumnIndex($i + 1).$line;
            if ($i >= $numericFrom && $i <= $numericTo && $value !== '' && is_numeric($value)) {
                $sheet->setCellValueExplicit($cell, $value, DataType::TYPE_NUMERIC);
                $sheet->getStyle($cell)->getNumberFormat()->setFormatCode('#,##0.00');
            } else {
                $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
            }
        }
    }
}
