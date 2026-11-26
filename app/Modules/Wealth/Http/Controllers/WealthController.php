<?php

namespace App\Modules\Wealth\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Wealth\Models\Asset;
use App\Modules\Wealth\Models\Reconciliation;
use App\Modules\Wealth\Services\ReconciliationService;
use App\Modules\Wealth\Services\WealthService;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Patrimoine": assets and their monthly values, net worth history, and
 * the bank reconciliation of the workspace's balance.
 */
class WealthController extends Controller
{
    public function __construct(private WealthService $wealth, private ReconciliationService $reconciliations) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);
        abort_unless(Installed::netWorth(), 404);

        $history = $this->wealth->history($workspace);
        $rows = array_values($history);
        $current = $rows[count($rows) - 1];
        $previous = $rows[count($rows) - 2] ?? null;
        $month = CarbonImmutable::today()->format('Y-m');

        $chart = [
            'type' => 'line',
            'currency' => $workspace->currency,
            'labels' => array_map(fn ($r) => Format::month($r['month'].'-01', true), $rows),
            'datasets' => [
                ['label' => __('wealth.net_worth'), 'data' => array_map(fn ($r) => $r['net'], $rows), 'color' => 'actual'],
                ['label' => __('wealth.assets_total'), 'data' => array_map(fn ($r) => $r['assets'], $rows), 'color' => 'planned', 'dash' => 'dashed'],
                ['label' => __('wealth.liabilities'), 'data' => array_map(fn ($r) => $r['liabilities'], $rows), 'color' => 'projected', 'dash' => 'dotted'],
            ],
        ];

        $reconcile = Installed::reconciliation();

        return view('wealth.index', [
            'workspace' => $workspace,
            'assets' => $this->wealth->assets($workspace),
            'history' => array_reverse($rows),
            'current' => $current,
            'previous' => $previous,
            'chart' => $chart,
            'month' => $month,
            'reconcile' => $reconcile,
            'appBalance' => $reconcile ? $this->reconciliations->appBalance($workspace, $month) : null,
            'reconciliations' => $reconcile ? Reconciliation::query()->with(['author:id,name', 'asset:id,name'])->latest('reconciled_on')->latest('id')->limit(12)->get() : collect(),
            'lastReconciliation' => $reconcile ? $this->reconciliations->last($workspace) : null,
            'canEdit' => $request->user()->can('editPlan', $workspace),
        ]);
    }

    public function storeAsset(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        abort_unless(Installed::netWorth(), 404);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(Asset::KINDS)],
            'value' => ['required', 'string', 'max:60'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $value = Dec::parseUserAmount($data['value'], 'value', allowZero: true);
        $asset = new Asset(['name' => trim($data['name']), 'kind' => $data['kind'], 'created_by' => $request->user()->id]);
        $asset->workspace_id = $workspace->id;
        $asset->save();
        $this->wealth->setValue($workspace, $asset, $request->user(), $this->month($data['month'] ?? null), $value);

        return back()->with('toast', __('wealth.asset_created'));
    }

    public function updateAsset(Request $request, Workspace $workspace, Asset $asset): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(Asset::KINDS)],
        ]);
        $asset->fill(['name' => trim($data['name']), 'kind' => $data['kind']])->save();

        return back()->with('toast', __('common.saved'));
    }

    /** Archive (sold, closed): it stops counting from this month; kept in the history. */
    public function archiveAsset(Request $request, Workspace $workspace, Asset $asset): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $asset->forceFill(['archived_at' => $asset->archived_at ? null : now()])->save();

        return back()->with('toast', __('wealth.asset_archived'));
    }

    public function destroyAsset(Request $request, Workspace $workspace, Asset $asset): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $asset->delete();

        return back()->with('toast', __('common.deleted'));
    }

    public function storeValue(Request $request, Workspace $workspace, Asset $asset): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'value' => ['required', 'string', 'max:60'],
            'month' => ['nullable', 'date_format:Y-m'],
        ]);
        $this->wealth->setValue($workspace, $asset, $request->user(), $this->month($data['month'] ?? null), Dec::parseUserAmount($data['value'], 'value', allowZero: true));

        return back()->with('toast', __('wealth.value_saved'));
    }

    public function reconcile(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        abort_unless(Installed::reconciliation(), 404);
        $data = $request->validate([
            'statement_balance' => ['required', 'string', 'max:60'],
            'month' => ['nullable', 'date_format:Y-m'],
            'asset' => ['nullable', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);
        $asset = ! empty($data['asset']) ? Asset::query()->where('public_id', $data['asset'])->firstOrFail() : null;
        $statement = Dec::parseUserAmount($data['statement_balance'], 'statement_balance', allowNegative: true, allowZero: true);
        $month = $this->month($data['month'] ?? null);
        $rec = $this->reconciliations->reconcile($workspace, $request->user(), $month, $statement, $asset, $data['note'] ?? null);
        $toast = $rec->difference === '0.00'
            ? __('wealth.reconcile.matches')
            : __('wealth.reconcile.adjusted', ['amount' => Format::money($rec->difference, $workspace->currency, signed: true)]);

        return back()->with('toast', $toast.$this->redo($workspace, $month, $rec->difference !== '0.00'));
    }

    public function destroyReconciliation(Request $request, Workspace $workspace, Reconciliation $reconciliation): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $moved = $reconciliation->balance_adjustment_id !== null;
        $month = $reconciliation->month->format('Y-m');
        $this->reconciliations->delete($workspace, $reconciliation);

        return back()->with('toast', __('wealth.reconcile.deleted').$this->redo($workspace, $month, $moved));
    }

    /** "To redo: reconciliation of March." when an adjustment moves later balances. */
    private function redo(Workspace $workspace, string $month, bool $moved): string
    {
        if (! $moved) {
            return '';
        }
        $later = $this->reconciliations->later($workspace, $month)->map(fn ($r) => Format::month($r->month))->unique()->implode(', ');

        return $later === '' ? '' : ' '.__('wealth.reconcile.redo', ['months' => $later]);
    }

    private function month(?string $month): string
    {
        $current = CarbonImmutable::today()->format('Y-m');

        return $month && $month <= $current ? $month : $current;
    }
}
