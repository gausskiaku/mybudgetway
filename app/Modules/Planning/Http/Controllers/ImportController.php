<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Import\ImportService;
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
        $year = now()->year;

        return response()->streamDownload(function () use ($kind, $year) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [__('import.template.month'), __('import.template.category'), __('import.template.member'), __('import.template.amount')]);
            foreach ([[1, 'groceries', '850.00'], [1, 'transport', '210.50'], [2, 'groceries', '900.00']] as [$m, $cat, $amount]) {
                fputcsv($out, [sprintf('%04d-%02d', $year, $m), __('import.template.example_'.$cat), $kind === 'actual' ? __('import.template.example_member') : '', $amount]);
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
