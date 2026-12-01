<?php

namespace App\Modules\Identity\Services;

use App\Modules\Debts\Services\DebtService;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\ExportService;
use App\Modules\Shared\Audit\SecurityLogger;
use App\Modules\Shared\Support\Installed;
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
        $book->getProperties()->setCreator(brand_name());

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

            // Net worth: accounts and property with their monthly values.
            if (Installed::netWorth()) {
                $values = DB::table('asset_values as v')->join('assets as a', 'a.id', '=', 'v.asset_id')->where('v.workspace_id', $ws->id)
                    ->orderBy('a.name')->orderBy('v.month')->get(['a.name', 'a.kind', 'v.month', 'v.value']);
                if ($values->isNotEmpty()) {
                    $rows = [[__('wealth.asset_name'), __('wealth.kind'), __('wealth.month'), __('wealth.value')]];
                    foreach ($values as $v) {
                        $rows[] = [ExportService::safe($v->name), __('wealth.kinds.'.$v->kind), substr((string) $v->month, 0, 7), ['n', $v->value]];
                    }
                    $this->rows($book->createSheet()->setTitle($this->title($prefix.' '.__('wealth.title'))), $rows);
                }
            }

            // Savings circles and their turns.
            if (Installed::circles()) {
                $turns = DB::table('circle_movements as m')->join('circles as c', 'c.id', '=', 'm.circle_id')->where('m.workspace_id', $ws->id)
                    ->orderBy('m.occurred_on')->get(['c.name', 'm.type', 'm.round', 'm.amount', 'm.occurred_on']);
                if ($turns->isNotEmpty()) {
                    $rows = [[__('circles.title'), __('reports.columns.type'), __('reports.columns.amount'), __('reports.columns.date')]];
                    foreach ($turns as $t) {
                        $rows[] = [ExportService::safe($t->name), __('circles.types.'.$t->type).' '.$t->round, ['n', $t->amount], $t->occurred_on];
                    }
                    $this->rows($book->createSheet()->setTitle($this->title($prefix.' '.__('circles.title'))), $rows);
                }
            }

            // Debts and their repayments (one row per debt, then one per repayment).
            if (! DebtService::installed()) {
                continue;
            }
            $debts = DB::table('debts')->where('workspace_id', $ws->id)->orderBy('started_on')->orderBy('id')
                ->get(['id', 'direction', 'person_name', 'amount', 'started_on', 'due_date', 'status']);
            $payments = DB::table('debt_payments')->where('workspace_id', $ws->id)->orderBy('paid_on')->get(['debt_id', 'amount', 'paid_on'])->groupBy('debt_id');
            $rows = [[__('debts.person'), __('reports.columns.type'), __('reports.columns.amount'), __('reports.columns.date'), __('debts.due'), __('reports.columns.status')]];
            foreach ($debts as $d) {
                $rows[] = [ExportService::safe($d->person_name), __('debts.directions.'.$d->direction), ['n', $d->amount], $d->started_on, (string) $d->due_date, __('debts.states.'.$d->status)];
                foreach ($payments->get($d->id, collect()) as $p) {
                    $rows[] = [ExportService::safe($d->person_name), __('debts.payments'), ['n', $p->amount], $p->paid_on, '', ''];
                }
            }
            $sheet = $book->createSheet()->setTitle($this->title($prefix.' '.__('debts.title')));
            $this->rows($sheet, $rows);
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
