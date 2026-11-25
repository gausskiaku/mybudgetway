<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Import\ImportService;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\ImportBatch;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ImportController extends Controller
{
    public const MAX_KB = 2048;

    public function __construct(private ImportService $imports) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('editPlan', $workspace);

        return view('import.index', [
            'workspace' => $workspace,
            'batches' => ImportBatch::query()->with('author:id,name')->latest('id')->limit(20)->get(),
            'members' => $this->members($workspace),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.self::MAX_KB, 'mimes:xlsx,csv,txt', 'mimetypes:application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/zip,application/octet-stream,text/csv,text/plain,application/csv,application/vnd.ms-excel'],
            'kind' => ['required', Rule::in([ImportBatch::PLAN, ImportBatch::ACTUAL])],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);

        $batch = $this->imports->upload($workspace, $request->user(), $request->file('file'), $data['kind'], (int) $data['year']);

        return redirect()->route('workspace.import.show', [$workspace, $batch]);
    }

    public function show(Workspace $workspace, ImportBatch $batch): View
    {
        $this->authorize('editPlan', $workspace);

        $preview = $batch->status === 'preview' ? $this->imports->preview($workspace, $batch) : null;
        $members = $this->members($workspace);

        return view('import.show', [
            'workspace' => $workspace,
            'batch' => $batch,
            'preview' => $preview,
            'members' => $members,
            // Member labels from the file matched to members by name.
            'memberGuess' => collect($preview['members'] ?? [])->mapWithKeys(fn ($label) => [$label => array_search(mb_strtolower($label), array_map('mb_strtolower', $members), true) ?: 'shared'])->all(),
        ]);
    }

    public function confirm(Request $request, Workspace $workspace, ImportBatch $batch): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'mapping' => ['array'],
            'mapping.*' => ['string', 'max:26'],
            'members' => ['array'],
            'members.*' => ['string', 'max:26'],
            'confirm' => ['accepted'],
        ]);

        $count = $this->imports->confirm($workspace, $batch, $request->user(), $data['mapping'] ?? [], $data['members'] ?? []);

        return redirect()->route('workspace.import', $workspace)->with([
            'toast' => trans_choice('import.done', $count, ['count' => $count]),
            'undo_url' => route('workspace.import.undo', [$workspace, $batch]),
            'undo_method' => 'POST',
        ]);
    }

    public function undo(Request $request, Workspace $workspace, ImportBatch $batch): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $this->imports->undo($workspace, $batch, $request->user());

        return redirect()->route('workspace.import', $workspace)->with('toast', __('import.undone'));
    }

    public function destroy(Workspace $workspace, ImportBatch $batch): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        abort_unless($batch->status === 'preview', 404);
        $batch->delete();

        return redirect()->route('workspace.import', $workspace)->with('toast', __('import.cancelled'));
    }

    /**
     * Blank CSV templates with invented example lines.
     */
    public function template(Request $request, Workspace $workspace): StreamedResponse
    {
        $this->authorize('view', $workspace);
        $kind = $request->query('kind') === 'actual' ? 'actual' : 'plan';

        // Built from this space: its own categories (in the viewer's language),
        // its real members, and months from the space's start month on.
        $categories = Category::query()->active()->topLevel()->expense()->orderBy('sort')->limit(3)->get()->pluck('name')->all() ?: [__('import.template.example_groceries')];
        $members = array_values($this->members($workspace));
        $first = $workspace->startMonth()->max(now()->toImmutable()->startOfMonth());
        $rows = [];
        foreach ([[0, 0, '850.00'], [0, 1, '210.50'], [1, 0, '900.00']] as $i => [$offset, $cat, $amount]) {
            $rows[] = [
                $first->addMonths($offset)->format('Y-m'),
                $categories[$cat] ?? $categories[0],
                $kind === 'actual' ? ($members[$i % max(1, count($members))] ?? '') : '',
                $amount,
            ];
        }

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('import.template.month'), __('import.template.category'), __('import.template.member'), __('import.template.amount')]);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, 'mybudgetway-import-'.$kind.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return array<string, string> public id => name
     */
    private function members(Workspace $workspace): array
    {
        return User::query()->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))
            ->orderBy('name')->pluck('name', 'public_id')->all();
    }
}
