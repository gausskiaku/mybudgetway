<?php

namespace App\Modules\Household\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Engine\Support\Months;
use App\Modules\Household\Models\CashWithdrawal;
use App\Modules\Household\Models\MonthSettlement;
use App\Modules\Household\Services\MonthSettlementService;
use App\Modules\Household\Services\SplitService;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Clôture du mois" of a shared budget: who owes what, the family cash box,
 * what to do with a surplus, and the closed months.
 */
class SettlementController extends Controller
{
    public function __construct(private MonthSettlementService $settlements, private SplitService $split) {}

    public function show(Request $request, Workspace $workspace): View
    {
        $this->available($workspace);
        $this->authorize('view', $workspace);
        $closable = $this->settlements->lastClosableMonth();
        $history = $this->settlements->history($workspace);
        $next = $history->isNotEmpty() ? Months::add($history->first()->month->format('Y-m'), 1) : $closable;
        $raw = (string) $request->query('month', '');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw) ? $raw : min($next, Months::add($closable, 1));
        $month = max($month, $workspace->startMonth()->format('Y-m'));

        return view('household.settlement', [
            'workspace' => $workspace,
            'month' => $month,
            'report' => $this->settlements->report($workspace, $month),
            'closable' => $month <= $closable,
            'history' => $history,
            'cash' => $this->settlements->cash($workspace),
            'withdrawals' => CashWithdrawal::query()->withoutGlobalScopes()->with(['shares.user:id,name', 'goal:id,name'])
                ->where('workspace_id', $workspace->id)->orderByDesc('month')->orderByDesc('id')->limit(30)->get(),
            'members' => $this->split->members($workspace),
            'goals' => $workspace->goals()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('status', 'active')->orderBy('name')->get(['id', 'public_id', 'name']),
            'canEdit' => $request->user()->can('editPlan', $workspace),
            'canSettle' => $request->user()->can('createTransaction', $workspace),
        ]);
    }

    public function close(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->available($workspace);
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'hand_out' => ['nullable', 'array', 'max:10'],
            'hand_out.*.type' => ['nullable', Rule::in(['goal', 'share'])],
            'hand_out.*.amount' => ['nullable', 'string', 'max:60'],
            'hand_out.*.goal' => ['nullable', 'string', 'max:26'],
            'hand_out.*.label' => ['nullable', 'string', 'max:120'],
            'hand_out.*.percents' => ['nullable', 'array'],
            'hand_out.*.percents.*' => ['nullable', 'string', 'max:10'],
        ]);
        // Empty rows of the form are ignored.
        $handOut = array_values(array_filter($data['hand_out'] ?? [], fn ($c) => trim((string) ($c['amount'] ?? '')) !== ''));
        $this->settlements->close($workspace, $request->user(), $data['month'], $handOut);

        return redirect()->route('workspace.household.settlement', [$workspace, 'month' => $data['month']])->with('toast', __('household.settlement.closed'));
    }

    public function settled(Request $request, Workspace $workspace, MonthSettlement $monthSettlement): RedirectResponse
    {
        $this->available($workspace);
        $this->authorize('createTransaction', $workspace);
        $this->settlements->markSettled($monthSettlement, $request->user());

        return back()->with('toast', __('household.settlement.marked_settled'));
    }

    public function reopen(Workspace $workspace, MonthSettlement $monthSettlement): RedirectResponse
    {
        $this->available($workspace);
        $this->authorize('editPlan', $workspace);
        $this->settlements->reopen($workspace, $monthSettlement);

        return back()->with('toast', __('household.settlement.reopened'));
    }

    public function withdraw(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->available($workspace);
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'type' => ['required', Rule::in(['goal', 'share'])],
            'amount' => ['required', 'string', 'max:60'],
            'goal' => ['nullable', 'string', 'max:26'],
            'label' => ['nullable', 'string', 'max:120'],
            'percents' => ['nullable', 'array'],
            'percents.*' => ['nullable', 'string', 'max:10'],
        ]);
        $this->settlements->withdraw($workspace, $request->user(), $data);

        return back()->with('toast', __('household.settlement.withdrawn'));
    }

    public function cancelWithdrawal(Workspace $workspace, CashWithdrawal $cashWithdrawal): RedirectResponse
    {
        $this->available($workspace);
        $this->authorize('editPlan', $workspace);
        $this->settlements->cancelWithdrawal($workspace, $cashWithdrawal);

        return back()->with('toast', __('common.deleted'));
    }

    public function settings(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->available($workspace);
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'keeper' => ['nullable', 'string', 'max:26'],
            'strict' => ['nullable', 'boolean'],
            'payer_default' => ['required', Rule::in(['joint', 'member'])],
        ]);
        $keeper = null;
        if (! empty($data['keeper'])) {
            $keeper = $this->split->members($workspace)->firstWhere('public_id', $data['keeper']);
            abort_unless($keeper !== null, 422);
        }
        $workspace->forceFill([
            'cash_keeper_id' => $keeper?->id,
            'settlement_strict' => $request->boolean('strict'),
            'payer_default' => $data['payer_default'],
        ])->save();

        return back()->with('toast', __('common.saved'));
    }

    private function available(Workspace $workspace): void
    {
        abort_unless(Installed::settlement() && $workspace->type !== 'personal', 404);
    }
}
