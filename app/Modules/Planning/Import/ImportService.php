<?php

namespace App\Modules\Planning\Import;

use App\Modules\Engine\Support\M;
use App\Modules\Identity\Models\User;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\ImportBatch;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Guided import: upload → preview with category matching → confirm.
 * "plan"   rows become planned amounts (one per category and month);
 * "actual" rows become one summary transaction per category, member and
 *          month, marked as imported.
 * Every write is recorded in the batch so the whole import can be undone.
 */
class ImportService
{
    public function __construct(private SpreadsheetParser $parser, private PlanningService $planning) {}

    public function upload(Workspace $workspace, User $by, UploadedFile $file, string $kind, int $year): ImportBatch
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $ext = in_array($ext, ['xlsx', 'csv', 'txt'], true) ? ($ext === 'txt' ? 'csv' : $ext) : 'xlsx';

        // Parse from a private temporary copy, deleted right after.
        $tmp = storage_path('app/private/imports/'.Str::ulid().'.'.$ext);
        @mkdir(dirname($tmp), 0700, true);
        copy($file->getRealPath(), $tmp);
        try {
            $parsed = $this->parser->parse($tmp, $ext, $year);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['file' => __('import.errors.unreadable')]);
        } finally {
            @unlink($tmp);
        }

        if ($parsed['rows'] === []) {
            throw ValidationException::withMessages(['file' => __('import.errors.nothing_found')]);
        }

        $start = $workspace->startMonth()->format('Y-m');
        $before = count(array_filter($parsed['rows'], fn ($r) => $r['month'] < $start));
        $rows = array_values(array_filter($parsed['rows'], fn ($r) => $r['month'] >= $start));
        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('import.errors.before_start')]);
        }

        $batch = new ImportBatch([
            'kind' => $kind,
            'source' => $ext,
            'status' => 'preview',
            'payload' => ['rows' => $rows],
            'summary' => [
                'layout' => $parsed['layout'],
                'rows' => count($rows),
                'skipped' => $parsed['skipped'],
                'before_start' => $before,
                'labels' => count(array_unique(array_column($rows, 'label'))),
                'months' => count(array_unique(array_column($rows, 'month'))),
            ],
            'created_by' => $by->id,
        ]);
        $batch->workspace_id = $workspace->id;
        $batch->save();

        return $batch;
    }

    /**
     * Data for the preview screen (labels with their suggested category,
     * totals per month).
     *
     * @return array<string, mixed>
     */
    public function preview(Workspace $workspace, ImportBatch $batch): array
    {
        $rows = $batch->payload['rows'] ?? [];
        $categories = Category::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)
            ->whereNull('archived_at')->where('kind', 'expense')->orderBy('name')->get();
        $byName = $categories->keyBy(fn ($c) => mb_strtolower(trim($c->name)));

        $labels = [];
        foreach ($rows as $r) {
            $key = $r['label'];
            $labels[$key] ??= ['label' => $key, 'total' => M::zero($workspace->currency), 'count' => 0, 'suggested' => $byName[mb_strtolower(trim($key))]->public_id ?? 'new'];
            $labels[$key]['total'] = $labels[$key]['total']->plus(M::of($r['amount'], $workspace->currency));
            $labels[$key]['count']++;
        }

        $months = [];
        foreach ($rows as $r) {
            $months[$r['month']] = ($months[$r['month']] ?? M::zero($workspace->currency))->plus(M::of($r['amount'], $workspace->currency));
        }
        ksort($months);

        $members = collect($rows)->pluck('member')->filter()->unique()->values()->all();

        return [
            'labels' => array_map(fn ($l) => [...$l, 'total' => M::str($l['total'])], array_values($labels)),
            'months' => array_map(fn ($m) => M::str($m), $months),
            'members' => $members,
            'categories' => $categories,
        ];
    }

    /**
     * @param  array<string, string>  $mapping  label => category public id | 'new' | 'skip'
     * @param  array<string, string>  $memberMap  member label => user public id | 'shared'
     */
    public function confirm(Workspace $workspace, ImportBatch $batch, User $by, array $mapping, array $memberMap = []): int
    {
        if ($batch->status !== 'preview') {
            throw ValidationException::withMessages(['batch' => __('import.errors.already_done')]);
        }
        $rows = $batch->payload['rows'] ?? [];

        return DB::transaction(function () use ($workspace, $batch, $by, $mapping, $memberMap, $rows) {
            $created = ['categories' => [], 'entries' => [], 'transactions' => []];
            $targets = [];
            foreach (array_unique(array_column($rows, 'label')) as $label) {
                $choice = $mapping[$label] ?? 'new';
                if ($choice === 'skip') {
                    continue;
                }
                if ($choice === 'new') {
                    $existing = Category::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower($label)])->whereNull('archived_at')->first();
                    if ($existing) {
                        $targets[$label] = $existing;

                        continue;
                    }
                    $cat = new Category(['kind' => 'expense', 'name' => $label, 'icon' => 'dots', 'color' => Category::COLORS[8], 'sort' => 900]);
                    $cat->workspace_id = $workspace->id;
                    $cat->save();
                    $created['categories'][] = $cat->id;
                    $targets[$label] = $cat;
                } else {
                    $targets[$label] = Category::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)
                        ->where('public_id', $choice)->firstOrFail();
                }
            }

            // In a personal space every row belongs to its owner (no "shared").
            $members = $workspace->type === 'personal' ? array_fill_keys(array_keys($memberMap), $workspace->owner_id) : $this->memberIds($workspace, $memberMap);
            $count = 0;

            if ($batch->kind === ImportBatch::PLAN) {
                // Same category and month appearing twice are added together.
                $totals = [];
                foreach ($rows as $r) {
                    if (! isset($targets[$r['label']])) {
                        continue;
                    }
                    $k = $targets[$r['label']]->id.'|'.$r['month'];
                    $totals[$k] = ['cat' => $targets[$r['label']], 'month' => $r['month'], 'amount' => ($totals[$k]['amount'] ?? M::zero($workspace->currency))->plus(M::of($r['amount'], $workspace->currency))];
                }
                foreach ($totals as $t) {
                    $month = CarbonImmutable::parse($t['month'].'-01');
                    $key = PlanEntry::lineKey(PlanEntry::EXPENSE, $t['cat']->id, null, null, 0);
                    $old = PlanEntry::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)
                        ->whereDate('month', $month->toDateString())->where('line_key', $key)->value('amount');
                    $entry = $this->planning->writeManual($workspace, PlanEntry::EXPENSE, $t['cat'], $month, M::str($t['amount']), $by, 'import');
                    $created['entries'][] = ['id' => $entry->id, 'old' => $old === null ? null : (string) $old];
                    $count++;
                }
            } else {
                $totals = [];
                foreach ($rows as $r) {
                    if (! isset($targets[$r['label']])) {
                        continue;
                    }
                    $memberId = $r['member'] !== null ? ($members[$r['member']] ?? null) : null;
                    $k = $targets[$r['label']]->id.'|'.$r['month'].'|'.($memberId ?? 0);
                    $totals[$k] = ['cat' => $targets[$r['label']], 'month' => $r['month'], 'member' => $memberId,
                        'amount' => ($totals[$k]['amount'] ?? M::zero($workspace->currency))->plus(M::of($r['amount'], $workspace->currency))];
                }
                foreach ($totals as $t) {
                    if ($t['amount']->isZero()) {
                        continue;
                    }
                    $tx = new Transaction([
                        'type' => Transaction::EXPENSE,
                        'amount' => M::str($t['amount']),
                        'occurred_on' => CarbonImmutable::parse($t['month'].'-01')->toDateString(),
                        'category_id' => $t['cat']->id,
                        'member_id' => $t['member'],
                        'description' => __('import.imported_description'),
                        'created_by' => $by->id,
                    ]);
                    $tx->workspace_id = $workspace->id;
                    $tx->import_batch_id = $batch->id;
                    $tx->save();
                    TransactionService::markReview($workspace, $tx->occurred_on->toDateString());
                    $created['transactions'][] = $tx->id;
                    $count++;
                }
            }

            $batch->forceFill([
                'status' => 'done',
                'applied_at' => now(),
                'payload' => ['written' => $created], // parsed rows are dropped once applied
                'summary' => array_merge($batch->summary ?? [], ['written' => $count, 'categories_created' => count($created['categories'])]),
            ])->save();

            return $count;
        });
    }

    /**
     * Removes everything the batch wrote: imported transactions, imported
     * plan amounts (previous amounts restored) and the categories it created
     * when nothing else uses them.
     */
    public function undo(Workspace $workspace, ImportBatch $batch, User $by): void
    {
        if ($batch->status !== 'done') {
            throw ValidationException::withMessages(['batch' => __('import.errors.not_undoable')]);
        }
        $written = $batch->payload['written'] ?? ['categories' => [], 'entries' => [], 'transactions' => []];

        DB::transaction(function () use ($workspace, $batch, $by, $written) {
            Transaction::withTrashed()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)
                ->whereIn('id', $written['transactions'])->get()->each(function (Transaction $tx) use ($workspace) {
                    TransactionService::markReview($workspace, $tx->occurred_on->toDateString());
                    $tx->forceDelete();
                });

            foreach ($written['entries'] as $e) {
                $entry = PlanEntry::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->find($e['id']);
                if (! $entry) {
                    continue;
                }
                $current = (string) $entry->amount;
                if ($e['old'] === null) {
                    $this->planning->logRevision($workspace, $entry, $current, null, $by, 'import');
                    $entry->delete();
                } else {
                    $entry->amount = $e['old'];
                    $entry->save();
                    $this->planning->logRevision($workspace, $entry, $current, $e['old'], $by, 'import');
                }
            }

            foreach ($written['categories'] as $id) {
                $used = Transaction::withTrashed()->withoutGlobalScope('workspace')->where('category_id', $id)->exists()
                    || PlanEntry::query()->withoutGlobalScope('workspace')->where('category_id', $id)->exists()
                    || Category::query()->withoutGlobalScope('workspace')->where('parent_id', $id)->exists();
                if (! $used) {
                    Category::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->whereKey($id)->first()?->delete();
                }
            }

            $batch->forceFill(['status' => 'undone', 'undone_at' => now()])->save();
        });
    }

    /**
     * @return array<string, int|null> member label => user id (null = shared)
     */
    private function memberIds(Workspace $workspace, array $memberMap): array
    {
        $ids = [];
        foreach ($memberMap as $label => $publicId) {
            $ids[$label] = $publicId === 'shared' || $publicId === '' ? null
                : WorkspaceMember::query()->where('workspace_id', $workspace->id)
                    ->whereHas('user', fn ($q) => $q->where('public_id', $publicId))->value('user_id');
        }

        return $ids;
    }
}
