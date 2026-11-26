<?php

namespace App\Modules\Debts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Debts\Models\Debt;
use App\Modules\Debts\Models\DebtPayment;
use App\Modules\Debts\Services\DebtService;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DebtController extends Controller
{
    public function __construct(private DebtService $debts) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $all = $this->debts->summaries($workspace);
        $isOpen = fn ($s) => in_array($s['state'], [Debt::OPEN, 'overdue'], true);

        return view('debts.index', [
            'workspace' => $workspace,
            'totals' => $this->debts->totals($workspace, $all),
            'iOwe' => $all->filter(fn ($s) => $isOpen($s) && $s['debt']->iOwe())->values(),
            'owedToMe' => $all->filter(fn ($s) => $isOpen($s) && ! $s['debt']->iOwe())->values(),
            'closed' => $all->reject($isOpen)->sortByDesc(fn ($s) => $s['debt']->settled_at?->timestamp ?? 0)->values(),
            'canEdit' => $request->user()->can('createTransaction', $workspace),
        ]);
    }

    public function show(Request $request, Workspace $workspace, Debt $debt): View
    {
        $this->authorize('view', $workspace);

        return view('debts.show', [
            'workspace' => $workspace,
            'summary' => $this->debts->summary($debt, $workspace),
            'payments' => $debt->payments()->with('author:id,name')->orderByDesc('paid_on')->orderByDesc('id')->get(),
            'canEdit' => $request->user()->can('createTransaction', $workspace),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);

        $debt = $this->debts->create($workspace, $request->user(), $this->validated($request, creating: true));

        return redirect()->route('workspace.debts.show', [$workspace, $debt])->with('toast', __('debts.created'));
    }

    public function update(Request $request, Workspace $workspace, Debt $debt): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);

        $this->debts->update($workspace, $debt, $this->validated($request, creating: false));

        return back()->with('toast', __('common.saved'));
    }

    public function destroy(Request $request, Workspace $workspace, Debt $debt): RedirectResponse
    {
        abort_unless($request->user()->can('editPlan', $workspace) || $debt->created_by === $request->user()->id, 403);
        $this->debts->delete($workspace, $debt);

        return redirect()->route('workspace.debts', $workspace)->with('toast', __('debts.deleted'));
    }

    public function status(Request $request, Workspace $workspace, Debt $debt): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);
        $data = $request->validate(['status' => ['required', Rule::in([Debt::OPEN, Debt::CANCELLED])]]);

        $this->debts->setStatus($workspace, $debt, $data['status']);

        return back()->with('toast', __('debts.status_changed.'.$data['status']));
    }

    public function storePayment(Request $request, Workspace $workspace, Debt $debt): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);

        $data = $request->validate([
            'amount' => ['required', 'string', 'max:60'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        $payment = $this->debts->addPayment($workspace, $debt, $request->user(), Dec::parseUserAmount($data['amount']), $data['paid_on'], $data['note'] ?? null);
        $debt->refresh();

        return back()->with([
            'toast' => $debt->status === Debt::SETTLED ? __('debts.payment_settled.'.$debt->direction) : __('debts.payment_added.'.$debt->direction),
            'undo_url' => route('workspace.debts.payments.destroy', [$workspace, $debt, $payment]),
            'undo_method' => 'DELETE',
        ]);
    }

    public function destroyPayment(Request $request, Workspace $workspace, Debt $debt, DebtPayment $payment): RedirectResponse
    {
        abort_unless($request->user()->can('editPlan', $workspace) || $payment->created_by === $request->user()->id, 403);
        $this->debts->deletePayment($workspace, $debt, $payment);

        return back()->with('toast', __('common.deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, bool $creating): array
    {
        $data = $request->validate([
            'direction' => [$creating ? 'required' : 'nullable', Rule::in(Debt::DIRECTIONS)],
            'person_name' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'string', 'max:60'],
            'started_on' => ['required', 'date', 'before_or_equal:today'],
            'due_date' => ['nullable', 'date', 'after_or_equal:started_on'],
            'affects_balance' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $data['person_name'] = trim($data['person_name']);
        $data['amount'] = Dec::parseUserAmount($data['amount'], 'amount');
        $data['affects_balance'] = $request->boolean('affects_balance');

        return $data;
    }
}
