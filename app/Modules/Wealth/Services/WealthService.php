<?php

namespace App\Modules\Wealth\Services;

use App\Modules\Circles\Services\CircleService;
use App\Modules\Debts\Models\Debt;
use App\Modules\Debts\Services\DebtService;
use App\Modules\Engine\NetWorth;
use App\Modules\Engine\Support\Months;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Support\Installed;
use App\Modules\Wealth\Models\Asset;
use App\Modules\Wealth\Models\AssetValue;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Net worth: assets valued by hand (one value per month, the last one
 * carried forward) minus the debts I owe. Computed by the engine (NetWorth),
 * never stored.
 */
class WealthService
{
    /**
     * @return Collection<int, Asset>
     */
    public function assets(Workspace $workspace, bool $withArchived = false): Collection
    {
        return Asset::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)
            ->when(! $withArchived, fn ($q) => $q->whereNull('archived_at'))
            ->orderByRaw("FIELD(kind, 'checking', 'savings', 'investment', 'house', 'vehicle', 'other')")->orderBy('name')->get();
    }

    /**
     * Net worth month by month, from $from to $to (Y-m). Default: the last
     * 12 months (or since the first value entered).
     *
     * @return array<string, array{month: string, assets: string, liabilities: string, net: string, by_asset: array<string, ?string>}>
     */
    public function history(Workspace $workspace, ?string $from = null, ?string $to = null): array
    {
        $to ??= CarbonImmutable::today()->format('Y-m');
        $assets = $this->assets($workspace, withArchived: true);
        $values = [];
        foreach ($assets as $a) {
            $values[$a->public_id] = [];
        }
        $first = null;
        $rows = DB::table('asset_values as v')->join('assets as a', 'a.id', '=', 'v.asset_id')
            ->where('v.workspace_id', $workspace->id)->orderBy('v.month')
            ->get(['a.public_id', 'v.month', 'v.value', 'a.archived_at']);
        foreach ($rows as $r) {
            $ym = substr((string) $r->month, 0, 7);
            $values[$r->public_id][$ym] = (string) $r->value;
            $first = $first === null ? $ym : min($first, $ym);
        }
        // An archived asset (sold) counts until the month it was archived.
        foreach ($assets as $a) {
            if ($a->archived_at) {
                $values[$a->public_id][$a->archived_at->format('Y-m')] = '0.00';
            }
        }
        $from ??= max(Months::add($to, -11), $first ?? $to);
        if ($from > $to) {
            $from = $to;
        }

        $rows = NetWorth::months($from, $to, $values, $this->liabilities($workspace), $workspace->currency);
        // My position in savings circles: what the group owes me, or what I owe it.
        if (Installed::circles() && DB::table('circle_movements')->where('workspace_id', $workspace->id)->exists()) {
            foreach ($rows as $ym => $row) {
                $circles = app(CircleService::class)->netWorthAt($workspace, $ym);
                $assets = BigDecimal::of($row['assets'])->plus($circles['assets'])->toScale(2);
                $liabilities = BigDecimal::of($row['liabilities'])->plus($circles['liabilities'])->toScale(2);
                $rows[$ym] = ['assets' => (string) $assets, 'liabilities' => (string) $liabilities, 'net' => (string) $assets->minus($liabilities)->toScale(2)] + $row;
            }
        }

        return $rows;
    }

    /**
     * Net worth of the current month, null when nothing is entered yet.
     *
     * @return array{month: string, assets: string, liabilities: string, net: string}|null
     */
    public function current(Workspace $workspace): ?array
    {
        if (! Installed::netWorth()) {
            return null;
        }
        $hasAssets = DB::table('asset_values')->where('workspace_id', $workspace->id)->exists();
        if (! $hasAssets) {
            return null;
        }
        $ym = CarbonImmutable::today()->format('Y-m');
        $row = $this->history($workspace, $ym, $ym)[$ym];
        unset($row['by_asset']);

        return $row;
    }

    public function setValue(Workspace $workspace, Asset $asset, User $by, string $month, string $value): AssetValue
    {
        $month = CarbonImmutable::parse($month.'-01')->toDateString();
        $row = AssetValue::query()->withoutGlobalScope('workspace')->where('asset_id', $asset->id)->whereDate('month', $month)->first()
            ?? new AssetValue(['asset_id' => $asset->id, 'month' => $month]);
        $row->workspace_id = $workspace->id;
        $row->fill(['value' => $value, 'created_by' => $by->id])->save();

        return $row;
    }

    /**
     * Debts I owe for the net worth: original amount, repayments of the
     * principal (interest does not lower the debt), cancellation day.
     *
     * @return list<array{amount: string, started_on: string, payments: list<array{date: string, principal: string}>, closed_on: ?string}>
     */
    public function liabilities(Workspace $workspace): array
    {
        if (! DebtService::installed()) {
            return [];
        }
        $principal = Installed::debtPlans() ? 'amount - interest' : 'amount';
        $debts = DB::table('debts')->where('workspace_id', $workspace->id)->where('direction', Debt::I_OWE)
            ->get(['id', 'amount', 'started_on', 'status', 'settled_at']);
        $payments = DB::table('debt_payments')->whereIn('debt_id', $debts->pluck('id')->all() ?: [0])
            ->selectRaw("debt_id, paid_on, {$principal} as principal")->get()->groupBy('debt_id');
        $out = [];
        foreach ($debts as $d) {
            $out[] = [
                'amount' => (string) $d->amount,
                'started_on' => substr((string) $d->started_on, 0, 10),
                'payments' => ($payments[$d->id] ?? collect())->map(fn ($p) => ['date' => substr((string) $p->paid_on, 0, 10), 'principal' => (string) $p->principal])->values()->all(),
                'closed_on' => $d->status === Debt::CANCELLED && $d->settled_at ? substr((string) $d->settled_at, 0, 10) : null,
            ];
        }

        return $out;
    }
}
