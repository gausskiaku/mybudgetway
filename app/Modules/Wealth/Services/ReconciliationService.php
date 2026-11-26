<?php

namespace App\Modules\Wealth\Services;

use App\Modules\Engine\Support\M;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Planning\Models\BalanceAdjustment;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Shared\Support\Format;
use App\Modules\Wealth\Models\Asset;
use App\Modules\Wealth\Models\Reconciliation;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Bank reconciliation: the balance shown by the bank at the end of a month
 * (today for the current month) is compared with the app's actual balance;
 * the difference becomes a balance adjustment with its reason, so the app
 * never drifts from the real account. The history keeps each check.
 */
class ReconciliationService
{
    public function __construct(private LedgerReader $reader, private WealthService $wealth) {}

    /** Actual balance of the app at the end of a month (Y-m), so far for the current month. */
    public function appBalance(Workspace $workspace, string $month): string
    {
        $result = $this->reader->result($workspace, max($month, CarbonImmutable::today()->format('Y-m')));

        return $result->month($month)->actualClosing;
    }

    public function reconcile(Workspace $workspace, User $by, string $month, string $statement, ?Asset $asset = null, ?string $note = null): Reconciliation
    {
        $start = $workspace->startMonth()->format('Y-m');
        $current = CarbonImmutable::today()->format('Y-m');
        if ($month < $start || $month > $current) {
            throw ValidationException::withMessages(['month' => __('wealth.reconcile.errors.month', ['month' => Format::month($start.'-01')])]);
        }

        return DB::transaction(function () use ($workspace, $by, $month, $statement, $asset, $note) {
            $cur = $workspace->currency;
            $app = M::of($this->appBalance($workspace, $month), $cur);
            $diff = M::of($statement, $cur)->minus($app);
            $adjustment = null;
            if (! $diff->isZero()) {
                $adjustment = new BalanceAdjustment([
                    'month' => $month.'-01',
                    'amount' => M::str($diff),
                    'reason' => __('wealth.reconcile.reason', ['amount' => Format::money($statement, $cur)]),
                    'created_by' => $by->id,
                ]);
                $adjustment->workspace_id = $workspace->id;
                $adjustment->save();
                MonthClosure::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
                    ->where('month', '>=', $month.'-01')->update(['needs_review' => true]);
            }
            $rec = new Reconciliation([
                'month' => $month.'-01',
                'reconciled_on' => CarbonImmutable::today()->toDateString(),
                'statement_balance' => $statement,
                'app_balance' => M::str($app),
                'difference' => M::str($diff),
                'balance_adjustment_id' => $adjustment?->id,
                'asset_id' => $asset?->id,
                'note' => $note,
                'created_by' => $by->id,
            ]);
            $rec->workspace_id = $workspace->id;
            $rec->save();
            // The account's value in the net worth follows the bank.
            if ($asset) {
                $this->wealth->setValue($workspace, $asset, $by, $month, $statement);
            }

            return $rec;
        });
    }

    /** Undo: the reconciliation and the adjustment it created. */
    public function delete(Workspace $workspace, Reconciliation $rec): void
    {
        DB::transaction(function () use ($workspace, $rec) {
            $adjustment = $rec->balance_adjustment_id ? BalanceAdjustment::query()->withoutGlobalScope('workspace')->find($rec->balance_adjustment_id) : null;
            $rec->delete();
            if ($adjustment) {
                $adjustment->delete();
                MonthClosure::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
                    ->where('month', '>=', $rec->month->toDateString())->update(['needs_review' => true]);
            }
        });
    }

    /**
     * Reconciliations of later months: an adjustment in an earlier month moves
     * every later balance, so they no longer match and must be redone.
     *
     * @return Collection<int, Reconciliation>
     */
    public function later(Workspace $workspace, string $month)
    {
        return Reconciliation::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)
            ->where('month', '>', $month.'-01')->orderBy('month')->get();
    }

    public function last(Workspace $workspace): ?Reconciliation
    {
        return Reconciliation::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->latest('reconciled_on')->latest('id')->first();
    }
}
