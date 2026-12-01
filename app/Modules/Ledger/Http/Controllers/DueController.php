<?php

namespace App\Modules\Ledger\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ledger\Services\DueService;
use App\Modules\Ledger\Services\TransactionService;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * One-tap confirmation of the fixed expenses whose date has come.
 */
class DueController extends Controller
{
    public function __construct(private DueService $due, private TransactionService $transactions) {}

    public function confirm(Request $request, Workspace $workspace, PlanEntry $entry): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);
        $data = $request->validate(['amount' => ['nullable', 'string', 'max:60'], 'closed_month' => ['nullable', 'in:reopen,review']]);
        abort_unless($entry->kind === PlanEntry::EXPENSE && $entry->recurring_rule_id !== null && $entry->expected_date !== null, 404);

        // Paying in a closed month marks it for review instead of failing.
        $this->transactions->guardClosedMonth($workspace, $entry->expected_date->toDateString(), $data['closed_month'] ?? TransactionService::CLOSED_REVIEW);
        $tx = $this->due->confirm($workspace, $entry, $request->user(), filled($data['amount'] ?? null) ? Dec::parseUserAmount($data['amount']) : null);

        return back()->with($tx ? [
            'toast' => __('recurring.due.confirmed', ['name' => $tx->description]),
            'undo_url' => route('workspace.due.undo', [$workspace, $entry, 'tx' => $tx->public_id]),
        ] : ['toast' => __('common.already_saved')]);
    }

    public function confirmAll(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);
        $count = 0;
        foreach ($this->due->list($workspace) as $entry) {
            $this->transactions->guardClosedMonth($workspace, $entry->expected_date->toDateString(), TransactionService::CLOSED_REVIEW);
            $count += $this->due->confirm($workspace, $entry, $request->user()) ? 1 : 0;
        }

        return back()->with('toast', trans_choice('recurring.due.all_confirmed', $count, ['count' => $count]));
    }

    /** "Not this time": nothing is recorded and it is not asked again. */
    public function skip(Workspace $workspace, PlanEntry $entry): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);
        abort_unless($entry->kind === PlanEntry::EXPENSE && $entry->recurring_rule_id !== null, 404);
        $this->due->skip($entry);

        return back()->with('toast', __('recurring.due.skipped'));
    }

    /** Undo of a confirmation: the transaction goes away and the item is asked again. */
    public function undo(Request $request, Workspace $workspace, PlanEntry $entry): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);
        $tx = $workspace->transactions()->where('public_id', (string) $request->query('tx'))
            ->where('recurring_rule_id', $entry->recurring_rule_id)->firstOrFail();
        $this->authorize('delete', $tx);
        $this->transactions->delete($tx);
        $entry->forceFill(['auto_recorded_at' => null])->saveQuietly();

        return back()->with('toast', __('common.deleted'));
    }
}
