<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * "Received" button on expected income. One tap confirms the planned
 * amount; an edited amount records what really arrived (Scenario F).
 */
class IncomeReceiptController extends Controller
{
    public function __construct(private TransactionService $service) {}

    public function receive(Request $request, Workspace $workspace, PlanEntry $entry): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);

        $data = $request->validate([
            'amount' => ['nullable', 'string', 'max:60'],
            'occurred_on' => ['nullable', 'date'],
        ]);

        if ($entry->status === PlanEntry::RECEIVED) {
            return back()->with('toast', __('ledger.already_received'));
        }

        $tx = $this->service->receiveIncome($workspace, $request->user(), $entry, $data['amount'] ?? null, $data['occurred_on'] ?? null);

        return back()->with([
            'toast' => __('ledger.income_received'),
            'undo_url' => route('workspace.transactions.destroy', [$workspace, $tx]),
            'undo_method' => 'DELETE',
        ]);
    }

    public function cancel(Workspace $workspace, PlanEntry $entry): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $this->service->cancelIncome($entry);

        return back()->with('toast', __('ledger.income_cancelled'));
    }
}
