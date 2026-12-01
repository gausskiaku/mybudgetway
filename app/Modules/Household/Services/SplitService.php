<?php

namespace App\Modules\Household\Services;

use App\Modules\Engine\Split;
use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use App\Modules\Household\Models\HouseholdSettlement;
use App\Modules\Household\Models\MemberPeriod;
use App\Modules\Household\Models\SplitShare;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who owes what in a shared space.
 *
 *  - What each member put in, per month: shared expenses "paid by" that
 *    member (with their own card) and money paid into the space in their
 *    name (income recorded for that member: "contribution of Noah").
 *  - Each member's share of what the members put in is computed with the
 *    rule of that month (Engine\Split). Expenses paid from the joint account
 *    are funded by those contributions, so they are not counted twice.
 *  - The balance is cumulative: put in − share, month after month, plus the
 *    settlements made. Positive: the member put in more than their share.
 *  - The rule is dated: a change applies from the current month, earlier
 *    months keep the rule they had (settled months never reopen).
 */
class SplitService
{
    /**
     * Members in join order (the owner first).
     *
     * @return Collection<int, User>
     */
    public function members(Workspace $workspace): Collection
    {
        return User::query()->join('workspace_members as m', 'm.user_id', '=', 'users.id')
            ->where('m.workspace_id', $workspace->id)->orderBy('m.id')
            ->get(['users.id', 'users.public_id', 'users.name']);
    }

    /**
     * Everyone who is or was in the space.
     *
     * @return Collection<int, User>
     */
    public function everyone(Workspace $workspace): Collection
    {
        $current = $this->members($workspace);
        if (! Installed::memberPeriods()) {
            return $current;
        }

        return $current->concat(User::query()->whereIn('id', MemberPeriod::query()->where('workspace_id', $workspace->id)->select('user_id'))
            ->whereNotIn('id', $current->pluck('id'))->orderBy('id')->get(['id', 'public_id', 'name']));
    }

    /**
     * The people of a month: earlier months are never shared with someone who
     * arrived later, nor rewritten when someone leaves.
     *
     * @return Collection<int, User>
     */
    public function membersAt(Workspace $workspace, string $ym): Collection
    {
        if (! Installed::memberPeriods()) {
            return $this->members($workspace);
        }
        $periods = MemberPeriod::query()->where('workspace_id', $workspace->id)->get()->groupBy('user_id');

        return $this->everyone($workspace)->filter(fn (User $u) => ($periods[$u->id] ?? collect())->contains(fn (MemberPeriod $p) => $p->covers($ym)))->values();
    }

    /**
     * The rule in force for a month (default: the current one).
     *
     * @return array{mode: string, configured: bool, from: ?string, values: array<string, ?string>}
     */
    public function rule(Workspace $workspace, ?string $ym = null): array
    {
        $ym ??= CarbonImmutable::today()->format('Y-m');
        $rows = SplitShare::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->orderBy('from_month')->get();
        $months = $rows->map(fn ($r) => $r->from_month->format('Y-m'))->unique()->values();
        // Before the first rule: half and half, as the app showed then.
        $from = $months->filter(fn ($m) => $m <= $ym)->last();
        $chosen = $from ? $rows->filter(fn ($r) => $r->from_month->format('Y-m') === $from) : collect();
        $byUser = $chosen->keyBy('user_id');
        $values = [];
        foreach ($this->membersAt($workspace, $ym) as $u) {
            $v = $byUser[$u->id]->value ?? null;
            $values[$u->public_id] = $v !== null ? Dec::normalize($v) : null;
        }

        return ['mode' => $chosen->first()->mode ?? Split::EQUAL, 'configured' => $from !== null, 'from' => $from, 'values' => $values];
    }

    /**
     * Saves the rule from the current month on.
     *
     * @param  array<string, string|null>  $values  member public id => typed value
     */
    public function saveRule(Workspace $workspace, string $mode, array $values): void
    {
        if (! in_array($mode, Split::MODES, true)) {
            throw ValidationException::withMessages(['mode' => __('household.errors.mode')]);
        }
        $members = $this->members($workspace)->keyBy('public_id');
        $clean = [];
        foreach ($members as $pid => $u) {
            $raw = $values[$pid] ?? null;
            $clean[$pid] = in_array($mode, [Split::EQUAL, Split::POOL], true) || $raw === null || trim((string) $raw) === ''
                ? null
                : Dec::parseUserAmount((string) $raw, 'values.'.$pid, allowZero: true);
        }
        if ($mode === Split::PERCENT && ! Split::percentagesValid($clean)) {
            throw ValidationException::withMessages(['values' => __('household.errors.percent_total')]);
        }
        if (in_array($mode, [Split::INCOME, Split::FIXED], true)) {
            $total = array_reduce($clean, fn ($c, $v) => $c->plus($v ?? '0'), BigDecimal::zero());
            if (in_array(null, $clean, true) || ! $total->isPositive()) {
                throw ValidationException::withMessages(['values' => __('household.errors.amounts')]);
            }
        }

        $from = CarbonImmutable::today()->startOfMonth()->toDateString();
        DB::transaction(function () use ($workspace, $mode, $clean, $members, $from) {
            $workspace->forceFill(['split_mode' => $mode])->save();
            SplitShare::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->whereDate('from_month', $from)->delete();
            foreach ($clean as $pid => $value) {
                $row = new SplitShare(['user_id' => $members[$pid]->id, 'from_month' => $from, 'mode' => $mode, 'value' => $value]);
                $row->workspace_id = $workspace->id;
                $row->save();
            }
        });
    }

    /**
     * The month's figures and the balance accumulated up to that month.
     *
     * @return array{month: string, mode: string, configured: bool, percentages: array<string, string>, total: string, joint: string, members: list<array{key: string, name: string, percent: string, share_total: string, contributed: string, paid: string, share: string, balance: string}>, transfers: list<array{from: string, to: string, from_name: string, to_name: string, amount: string}>, settlements: Collection<int, HouseholdSettlement>}
     */
    public function month(Workspace $workspace, string $ym): array
    {
        $cur = $workspace->currency;
        $rule = $this->rule($workspace, $ym);
        $members = $this->everyone($workspace)->keyBy('public_id');
        $ids = $members->mapWithKeys(fn ($u) => [$u->id => $u->public_id]);
        $flows = $this->flows($workspace, Months::add($ym, 0), $ym, $ids);
        $m = $flows[$ym] ?? ['total' => '0.00', 'joint' => '0.00', 'paid' => [], 'contributed' => []];
        $weights = Split::weights($rule['mode'], $rule['values']);
        $shareOfTotal = Split::allocate($m['total'], $weights, $cur);
        $month = $this->balancesOf($m, $rule['mode'], $weights, $cur);

        $cumulative = $this->cumulative($workspace, $ym);
        // Someone who left stays visible until the accounts are even.
        foreach ($cumulative['balances'] as $pid => $b) {
            if (! isset($weights[$pid]) && $b !== '0.00') {
                $weights[$pid] = '0';
            }
        }
        $out = [];
        foreach ($weights as $pid => $w) {
            $out[] = [
                'key' => $pid,
                'name' => (string) $members[$pid]->name,
                'percent' => Split::percentages($weights)[$pid],
                'share_total' => $shareOfTotal[$pid] ?? '0.00',
                'contributed' => $m['contributed'][$pid] ?? '0.00',
                'paid' => $m['paid'][$pid] ?? '0.00',
                'share' => $month['shares'][$pid] ?? '0.00',
                'month_balance' => $month['balances'][$pid] ?? '0.00',
                'balance' => $cumulative['balances'][$pid] ?? '0.00',
            ];
        }

        return [
            'month' => $ym,
            'mode' => $rule['mode'],
            'configured' => $rule['configured'],
            'percentages' => Split::percentages($weights),
            'total' => $m['total'],
            'joint' => $m['joint'],
            'members' => $out,
            'transfers' => array_map(fn ($t) => $t + ['from_name' => (string) $members[$t['from']]->name, 'to_name' => (string) $members[$t['to']]->name], $cumulative['transfers']),
            'settlements' => HouseholdSettlement::query()->withoutGlobalScope('workspace')->with(['from:id,name', 'to:id,name'])
                ->where('workspace_id', $workspace->id)->whereDate('month', $ym.'-01')->orderBy('id')->get(),
        ];
    }

    /**
     * Balances accumulated from the start of the space up to a month, each
     * month with its own rule, settlements included. They total zero.
     *
     * @return array{balances: array<string, string>, transfers: list<array{from: string, to: string, amount: string}>}
     */
    public function cumulative(Workspace $workspace, string $upTo): array
    {
        $cur = $workspace->currency;
        $members = $this->everyone($workspace);
        $keys = $members->pluck('public_id')->all();
        $ids = $members->mapWithKeys(fn ($u) => [$u->id => $u->public_id]);
        $start = $workspace->startMonth()->format('Y-m');
        $balances = array_fill_keys($keys, M::zero($cur));
        foreach ($this->flows($workspace, $start, $upTo, $ids) as $ym => $m) {
            $rule = $this->rule($workspace, $ym);
            $b = $this->balancesOf($m, $rule['mode'], Split::weights($rule['mode'], $rule['values']), $cur);
            foreach ($b['balances'] as $pid => $v) {
                $balances[$pid] = $balances[$pid]->plus(M::of($v, $cur));
            }
        }
        $settlements = DB::table('household_settlements')->where('workspace_id', $workspace->id)
            ->where('month', '<=', Months::lastDay($upTo))->get(['from_user_id', 'to_user_id', 'amount']);
        foreach ($settlements as $s) {
            foreach ([[$s->from_user_id, ''], [$s->to_user_id, '-']] as [$uid, $sign]) {
                $pid = $ids[$uid] ?? null;
                if ($pid !== null) {
                    $balances[$pid] = $balances[$pid]->plus(M::of($sign.$s->amount, $cur));
                }
            }
        }
        $out = array_map(fn ($m) => M::str($m), $balances);

        return ['balances' => $out, 'transfers' => Split::transfers($out, $cur)];
    }

    /**
     * Records the transfers that even out everything up to the month.
     */
    public function settle(Workspace $workspace, User $by, string $ym): int
    {
        return DB::transaction(function () use ($workspace, $by, $ym) {
            $members = $this->everyone($workspace)->keyBy('public_id');
            $count = 0;
            foreach ($this->cumulative($workspace, $ym)['transfers'] as $t) {
                $s = new HouseholdSettlement([
                    'month' => $ym.'-01',
                    'from_user_id' => $members[$t['from']]->id,
                    'to_user_id' => $members[$t['to']]->id,
                    'amount' => $t['amount'],
                    'settled_on' => CarbonImmutable::today()->toDateString(),
                    'created_by' => $by->id,
                ]);
                $s->workspace_id = $workspace->id;
                $s->save();
                $count++;
            }

            return $count;
        });
    }

    /**
     * Per month: shared spending (total, from the joint account), what each
     * member paid personally and what each paid into the space.
     *
     * @param  Collection<int, string>  $ids  user id => public id
     * @return array<string, array{total: string, joint: string, paid: array<string, string>, contributed: array<string, string>}>
     */
    private function flows(Workspace $workspace, string $from, string $to, Collection $ids): array
    {
        $out = [];
        $init = fn () => ['total' => '0.00', 'joint' => '0.00', 'paid' => [], 'contributed' => []];
        $add = fn (string $a, string $b) => (string) BigDecimal::of($a)->plus($b)->toScale(2);
        $range = [$from.'-01', Months::lastDay($to)];

        $rows = DB::table('transactions')->where('workspace_id', $workspace->id)->where('type', 'expense')
            ->whereNull('deleted_at')->whereNull('member_id')->whereBetween('occurred_on', $range)
            ->groupBy(DB::raw("DATE_FORMAT(occurred_on, '%Y-%m')"), 'paid_by')
            ->selectRaw("DATE_FORMAT(occurred_on, '%Y-%m') as ym, paid_by, SUM(amount) as total")->get();
        foreach ($rows as $r) {
            $out[$r->ym] ??= $init();
            $amount = Dec::normalize($r->total);
            $out[$r->ym]['total'] = $add($out[$r->ym]['total'], $amount);
            $pid = $r->paid_by !== null ? ($ids[$r->paid_by] ?? null) : null;
            if ($pid === null) {
                $out[$r->ym]['joint'] = $add($out[$r->ym]['joint'], $amount);
            } else {
                $out[$r->ym]['paid'][$pid] = $add($out[$r->ym]['paid'][$pid] ?? '0.00', $amount);
            }
        }

        // Money paid into the space in a member's name (their contribution).
        $rows = DB::table('transactions')->where('workspace_id', $workspace->id)->where('type', 'income')
            ->whereNull('deleted_at')->whereNotNull('member_id')->whereBetween('occurred_on', $range)
            ->groupBy(DB::raw("DATE_FORMAT(occurred_on, '%Y-%m')"), 'member_id')
            ->selectRaw("DATE_FORMAT(occurred_on, '%Y-%m') as ym, member_id, SUM(amount) as total")->get();
        foreach ($rows as $r) {
            $pid = $ids[$r->member_id] ?? null;
            if ($pid === null) {
                continue;
            }
            $out[$r->ym] ??= $init();
            $out[$r->ym]['contributed'][$pid] = $add($out[$r->ym]['contributed'][$pid] ?? '0.00', Dec::normalize($r->total));
        }
        ksort($out);

        return $out;
    }

    /**
     * @param  array<string, string>  $weights
     * @return array{shares: array<string, string>, balances: array<string, string>}
     */
    private function balancesOf(array $m, string $mode, array $weights, string $cur): array
    {
        if ($mode === Split::POOL || $weights === []) {
            $zero = array_map(fn () => '0.00', $weights);

            return ['shares' => $zero, 'balances' => $zero];
        }
        // Someone who paid without being a member that month is paid back entirely.
        foreach (array_keys($m['paid'] + $m['contributed']) as $pid) {
            $weights[$pid] ??= '0';
        }

        return Split::balances($this->putIn($m, array_keys($weights), $cur), $weights, $cur);
    }

    /**
     * What each member put in during a month: paid personally + contributed.
     *
     * @param  array{paid: array<string, string>, contributed: array<string, string>}  $m
     * @param  list<string>  $keys
     * @return array<string, string>
     */
    private function putIn(array $m, array $keys, string $cur): array
    {
        $out = [];
        foreach ($keys as $pid) {
            $out[$pid] = M::str(M::of($m['paid'][$pid] ?? '0', $cur)->plus(M::of($m['contributed'][$pid] ?? '0', $cur)));
        }

        return $out;
    }
}
