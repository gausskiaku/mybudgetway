<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\ExportService;
use App\Modules\Shared\Audit\SecurityLogger;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Export my data": profile + every workspace the user belongs to
 * (plan entries, transactions, goals and movements), as an Excel workbook.
 */
class DataExportService
{
    public function download(User $user): StreamedResponse
    {
        $book = new Spreadsheet;
        $book->getProperties()->setCreator('MyBudgetWay');

        $sheet = $book->getActiveSheet()->setTitle(mb_substr(__('account.export.profile'), 0, 31));
        $this->rows($sheet, [
            [__('auth.name'), ExportService::safe($user->name)],
            [__('auth.email'), $user->email],
            [__('common.language'), $user->locale],
            [__('settings.theme'), $user->theme],
            [__('account.export.created'), (string) $user->created_at],
        ]);

        $workspaces = Workspace::query()->forUser($user)->orderBy('id')->get();
        foreach ($workspaces as $i => $ws) {
            $prefix = mb_substr(($i + 1).' '.$ws->name, 0, 18);

            $plan = DB::table('plan_entries as p')
                ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
                ->leftJoin('income_sources as s', 's.id', '=', 'p.income_source_id')
                ->leftJoin('goals as g', 'g.id', '=', 'p.goal_id')
                ->where('p.workspace_id', $ws->id)->orderBy('p.month')
                ->get(['p.month', 'p.kind', DB::raw('COALESCE(c.name, s.name, g.name) as line'), 'p.amount', 'p.status']);
            $sheet = $book->createSheet()->setTitle($this->title($prefix.' '.__('account.export.plan')));
            $this->rows($sheet, array_merge(
                [[__('reports.columns.month'), __('reports.columns.type'), __('planning.line'), __('reports.columns.amount'), __('reports.columns.status')]],
                $plan->map(fn ($r) => [$r->month, $r->kind, ExportService::safe($r->line), ['n', $r->amount], $r->status])->all(),
            ));

            $tx = DB::table('transactions as t')
                ->leftJoin('categories as c', 'c.id', '=', 't.category_id')
                ->leftJoin('users as u', 'u.id', '=', 't.member_id')
                ->where('t.workspace_id', $ws->id)->whereNull('t.deleted_at')->orderBy('t.occurred_on')
                ->get(['t.occurred_on', 't.type', 't.amount', 'c.name as category', 'u.name as member', 't.description', 't.merchant']);
            $sheet = $book->createSheet()->setTitle($this->title($prefix.' '.__('reports.sheets.transactions')));
            $this->rows($sheet, array_merge(
                [[__('reports.columns.date'), __('reports.columns.type'), __('reports.columns.amount'), __('reports.columns.category'), __('reports.columns.member'), __('reports.columns.description'), __('reports.columns.merchant')]],
                $tx->map(fn ($t) => [$t->occurred_on, $t->type, ['n', $t->amount], ExportService::safe($t->category), ExportService::safe($t->member), ExportService::safe($t->description), ExportService::safe($t->merchant)])->all(),
            ));

            $moves = DB::table('goal_movements as m')->join('goals as g', 'g.id', '=', 'm.goal_id')
                ->where('m.workspace_id', $ws->id)->orderBy('m.occurred_on')
                ->get(['g.name', 'g.target_amount', 'm.type', 'm.amount', 'm.occurred_on']);
            $sheet = $book->createSheet()->setTitle($this->title($prefix.' '.__('nav.goals')));
            $this->rows($sheet, array_merge(
                [[__('nav.goals'), __('goals.target_amount'), __('reports.columns.type'), __('reports.columns.amount'), __('reports.columns.date')]],
                $moves->map(fn ($m) => [ExportService::safe($m->name), ['n', $m->target_amount], $m->type, ['n', $m->amount], $m->occurred_on])->all(),
            ));
        }

        $book->setActiveSheetIndex(0);
        SecurityLogger::audit('account.export', null, ['workspaces'], null);

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), 'mybudgetway-my-data.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function title(string $title): string
    {
        return mb_substr(str_replace(['*', ':', '/', '\\', '?', '[', ']'], ' ', $title), 0, 31);
    }

    /**
     * @param  list<list<mixed>>  $rows  a cell given as ['n', value] is numeric
     */
    private function rows($sheet, array $rows): void
    {
        foreach ($rows as $r => $cols) {
            foreach ($cols as $c => $value) {
                $cell = Coordinate::stringFromColumnIndex($c + 1).($r + 1);
                if (is_array($value)) {
                    $sheet->setCellValueExplicit($cell, (string) $value[1], DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                }
            }
        }
    }
}
