<?php

namespace App\Modules\Household\Services;

use App\Modules\Engine\Settlement;
use App\Modules\Engine\Support\Months;
use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Household\Models\CashWithdrawal;
use App\Modules\Household\Models\MonthSettlement;
use App\Modules\Household\Models\MonthSettlementMember;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\MonthRecapMailer;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\Exception\MathException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Month-end closing of a shared budget (see Engine\Settlement for the rules).
 *
 * Reads, for a month:
 *  - each member's contribution: the income planned that month for the
 *    income sources they are responsible for;
 *  - what each member paid: shared expenses (not of an equal-parts line)
 *    by "paid by";
 *  - the equal-parts lines (personal allowance, charity): their planned
 *    amount, shared in equal parts and deemed paid;
 *  - what the previous closed month carried (owed by the family, cash box,
 *    catch-up of the strict mode) and the cash taken out in the meantime.
 *
 * Closing freezes the report, locks the month's transactions and records
 * what is handed out of the surplus. Months are closed in order; only the
 * last closed month can be reopened.
 */
class MonthSettlementService
{
    public function __construct(private SplitService $split) {}

    /**
     * The report of a month: frozen when closed, computed live otherwise.
     *
     * @return array<string, mixed>
     */
    public function report(Workspace $workspace, string $ym): array
    {
        $closed = $this->closedMonth($workspace, $ym);
        if ($closed) {
            return $closed->snapshot + ['closed' => true, 'settlement' => $closed];
        }

        return $this->compute($workspace, $ym) + ['closed' => false, 'settlement' => null];
    }

    /**
     * Computes a month (without closing it). Blocking problems are listed in
     * "problems": the month cannot be closed while there is one.
     *
     * @param  list<array<string, mixed>>  $allocations  engine allocations (closing only)
     * @return array<string, mixed>
     */
    public function compute(Workspace $workspace, string $ym, array $allocations = []): array
    {
        $members = $this->split->membersAt($workspace, $ym);
        $byId = $members->keyBy('id');
        $everyone = $this->split->everyone($workspace)->keyBy('id');
        $range = [$ym.'-01', Months::lastDay($ym)];
        $problems = [];
        $notes = [];

        // Contributions: planned income of the sources each member is responsible for.
        $due = [];
        $incomes = DB::table('plan_entries')->where('workspace_id', $workspace->id)->where('kind', PlanEntry::INCOME)
            ->whereDate('month', $ym.'-01')->where('status', '!=', PlanEntry::CANCELLED)
            ->groupBy('member_id')->selectRaw('member_id, SUM(amount) as total')->get();
        foreach ($incomes as $row) {
            $total = Dec::normalize($row->total);
            if ($row->member_id === null) {
                if (Settlement::cents($total) !== 0) {
                    $problems[] = __('household.settlement.problems.income_without_member', ['amount' => Format::money($total, $workspace->currency)]);
                }

                continue;
            }
            $user = $byId[$row->member_id] ?? null;
            if (! $user) {
                $problems[] = __('household.settlement.problems.income_not_member', ['name' => $everyone[$row->member_id]->name ?? '?']);

                continue;
            }
            $due[$user->public_id] = $total;
        }
        if ($due === [] || array_sum(array_map(fn ($d) => Settlement::cents($d), $due)) === 0) {
            $problems[] = __('household.settlement.problems.no_contribution');
        }

        // Lines shared in equal parts: their planned amount, deemed paid by each.
        $equalCategories = DB::table('categories')->where('workspace_id', $workspace->id)->where('equal_parts', true)->pluck('name', 'id');
        $equalLines = [];
        if ($equalCategories->isNotEmpty()) {
            $planned = DB::table('plan_entries')->where('workspace_id', $workspace->id)->where('kind', PlanEntry::EXPENSE)
                ->whereDate('month', $ym.'-01')->where('status', '!=', PlanEntry::CANCELLED)
                ->whereIn('category_id', $equalCategories->keys())->groupBy('category_id', 'member_id')
                ->selectRaw('category_id, member_id, SUM(amount) as total')->get()->groupBy('category_id');
            foreach ($equalCategories as $id => $name) {
                // A line planned for one member (allowance of 150 for one, 100 for the other)
                // is theirs alone; only the shared part is split in equal parts.
                foreach ($planned[$id] ?? [] as $row) {
                    $amount = Dec::normalize($row->total);
                    if (Settlement::cents($amount) === 0) {
                        continue;
                    }
                    $owner = null;
                    if ($row->member_id !== null) {
                        $owner = $byId[$row->member_id]->public_id ?? null;
                        if ($owner === null) {
                            $problems[] = __('household.settlement.problems.equal_not_member', ['name' => $everyone[$row->member_id]->name ?? '?', 'category' => $name]);

                            continue;
                        }
                    }
                    $equalLines[] = ['key' => $id.($owner !== null ? ':'.$owner : ''), 'label' => (string) $name, 'amount' => $amount, 'member' => $owner];
                }
            }
        }

        // What each member paid: shared expenses of the month, by payer.
        // An expense for one member (member_id) is personal: it is not family spending.
        $expenses = DB::table('transactions as t')->leftJoin('categories as c', 'c.id', '=', 't.category_id')
            ->where('t.workspace_id', $workspace->id)->where('t.type', 'expense')->whereNull('t.deleted_at')
            ->whereNull('t.member_id')->whereBetween('t.occurred_on', $range)
            ->groupBy('t.category_id', 'c.name', 'c.equal_parts', 't.paid_by')
            ->selectRaw('t.category_id, c.name as category, c.equal_parts, t.paid_by, SUM(t.amount) as total, COUNT(*) as n')
            ->orderBy('c.name')->get();
        $paid = [];
        $byCategory = [];
        $ignored = '0.00';
        foreach ($expenses as $row) {
            $total = Dec::normalize($row->total);
            if ($row->equal_parts) {
                $ignored = Settlement::str(Settlement::cents($ignored) + Settlement::cents($total));

                continue;
            }
            if ($row->paid_by === null) {
                $problems[] = __('household.settlement.problems.no_payer', ['count' => $row->n, 'category' => $row->category ?? __('household.settlement.uncategorized'), 'amount' => Format::money($total, $workspace->currency)]);

                continue;
            }
            $user = $byId[$row->paid_by] ?? null;
            if (! $user) {
                $problems[] = __('household.settlement.problems.payer_not_member', ['name' => $everyone[$row->paid_by]->name ?? '?', 'amount' => Format::money($total, $workspace->currency)]);

                continue;
            }
            $paid[$user->public_id] = Settlement::str(Settlement::cents($paid[$user->public_id] ?? '0') + Settlement::cents($total));
            $cat = $row->category ?? __('household.settlement.uncategorized');
            $byCategory[$cat] ??= ['category' => $cat, 'total' => '0.00', 'by' => []];
            $byCategory[$cat]['total'] = Settlement::str(Settlement::cents($byCategory[$cat]['total']) + Settlement::cents($total));
            $byCategory[$cat]['by'][$user->public_id] = Settlement::str(Settlement::cents($byCategory[$cat]['by'][$user->public_id] ?? '0') + Settlement::cents($total));
        }
        // Expenses with no payer in a space where the joint account pays: say how to switch.
        $withoutPayer = $expenses->contains(fn ($row) => ! $row->equal_parts && $row->paid_by === null);
        if ($withoutPayer && $workspace->payer_default !== 'member') {
            $problems[] = __('household.settlement.problems.joint_mode');
        }
        if (Settlement::cents($ignored) !== 0) {
            $notes[] = __('household.settlement.notes.equal_expenses_ignored', ['amount' => Format::money($ignored, $workspace->currency)]);
        }

        // What the previous closing carried.
        $previous = $this->lastClosedBefore($workspace, $ym);
        $owedBefore = $catchUp = [];
        $cashBefore = '0.00';
        if ($previous) {
            if ($previous->month->format('Y-m') !== Months::add($ym, -1)) {
                $problems[] = __('household.settlement.problems.previous_open', ['month' => Format::month(Months::add($previous->month->format('Y-m'), 1).'-01')]);
            }
            $cashBefore = Dec::normalize($previous->cash_after);
            foreach ($previous->members()->get() as $m) {
                $pid = $m->user_id !== null ? ($everyone[$m->user_id]->public_id ?? null) : null;
                if ($pid === null) {
                    // A deleted account: what was carried for it must not vanish silently.
                    if (Settlement::cents(Dec::normalize($m->owed_after)) !== 0 || Settlement::cents(Dec::normalize($m->catch_up_next)) !== 0) {
                        $problems[] = __('household.settlement.problems.carried_not_member', ['name' => __('household.settlement.former_member')]);
                    }

                    continue;
                }
                if (! $members->contains('public_id', $pid) && (Settlement::cents(Dec::normalize($m->owed_after)) !== 0 || Settlement::cents(Dec::normalize($m->catch_up_next)) !== 0)) {
                    $problems[] = __('household.settlement.problems.carried_not_member', ['name' => $everyone[$m->user_id]->name]);

                    continue;
                }
                $owedBefore[$pid] = Dec::normalize($m->owed_after);
                $catchUp[$pid] = Dec::normalize($m->catch_up_next);
            }
        }
        $withdrawals = Dec::normalize((string) CashWithdrawal::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
            ->whereDate('month', $ym.'-01')->where('at_closing', false)->sum('amount'));

        $keeper = $workspace->cash_keeper_id ? ($byId[$workspace->cash_keeper_id]->public_id ?? null) : null;
        if ($workspace->cash_keeper_id && $keeper === null) {
            $problems[] = __('household.settlement.problems.keeper_not_member');
        }
        // The cash box carried is held by whoever kept it at the previous closing.
        $previousKeeper = $keeper;
        if ($previous) {
            $previousKeeper = $previous->keeper_id ? ($byId[$previous->keeper_id]->public_id ?? null) : null;
            if ($previous->keeper_id && $previousKeeper === null && Settlement::cents($cashBefore) !== 0) {
                $problems[] = __('household.settlement.problems.previous_keeper_not_member', ['name' => $everyone[$previous->keeper_id]->name ?? __('household.settlement.former_member')]);
                $previousKeeper = $keeper;
            }
        }

        $keys = $members->pluck('public_id')->all();
        $result = null;
        if ($keys === []) {
            $problems[] = __('household.settlement.problems.no_member');
        } else {
            try {
                $result = Settlement::close([
                    'members' => $keys,
                    'due' => $due,
                    'paid' => $paid,
                    'equal_lines' => $equalLines,
                    'owed_before' => $owedBefore,
                    'catch_up' => $catchUp,
                    'cash_before' => $cashBefore,
                    'withdrawals' => $withdrawals,
                    'allocations' => $allocations,
                    'keeper' => $keeper,
                    'previous_keeper' => $previousKeeper,
                    'strict' => (bool) $workspace->settlement_strict,
                ]);
            } catch (InvalidArgumentException $e) {
                $problems[] = __('household.settlement.problems.invalid', ['reason' => $e->getMessage()]);
            }
        }

        $names = $everyone->mapWithKeys(fn ($u) => [$u->public_id => (string) $u->name])->all();

        return [
            'month' => $ym,
            'currency' => $workspace->currency,
            'names' => $names,
            'keeper_name' => $keeper !== null ? $names[$keeper] : null,
            'result' => $result,
            'by_category' => array_values($byCategory),
            'problems' => array_values(array_unique($problems)),
            'notes' => $notes,
            'previous' => $previous?->month->format('Y-m'),
        ];
    }

    /**
     * Closes a month: freezes the report, records what is handed out of the
     * surplus and locks the month's transactions.
     *
     * @param  list<array{type: string, amount: string, goal?: string, percents?: array<string, string>, label?: string}>  $handOut
     */
    public function close(Workspace $workspace, User $by, string $ym, array $handOut = []): MonthSettlement
    {
        if ($ym > $this->lastClosableMonth()) {
            throw ValidationException::withMessages(['month' => __('household.settlement.errors.not_ended')]);
        }
        if ($ym < $workspace->startMonth()->format('Y-m')) {
            throw ValidationException::withMessages(['month' => __('household.settlement.errors.before_start')]);
        }

        return DB::transaction(function () use ($workspace, $by, $ym, $handOut) {
            // One closing at a time per space.
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->first();
            if ($this->closedMonth($workspace, $ym)) {
                throw ValidationException::withMessages(['month' => __('household.settlement.errors.already_closed')]);
            }
            if (MonthSettlement::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('month', '>', $ym.'-01')->exists()) {
                throw ValidationException::withMessages(['month' => __('household.settlement.errors.later_closed')]);
            }

            $choices = $this->choices($workspace, $ym, $handOut);
            if ($choices !== []) {
                $surplus = $this->compute($workspace, $ym)['result']['surplus'] ?? '0.00';
                $total = array_sum(array_map(fn ($c) => Settlement::cents($c['amount']), $choices));
                if ($total > Settlement::cents($surplus)) {
                    throw ValidationException::withMessages(['hand_out' => __('household.settlement.errors.too_much', ['amount' => Format::money($surplus, $workspace->currency)])]);
                }
            }
            $data = $this->compute($workspace, $ym, $this->allocations($choices));
            if ($data['problems'] !== [] || $data['result'] === null) {
                throw ValidationException::withMessages(['month' => $data['problems'] ?: [__('household.settlement.errors.cannot_close')]]);
            }
            $r = $data['result'];
            // Remembered so reopening only undoes the planning closure this closing made.
            $planningClosedBefore = app(PlanningService::class)->isClosed($workspace, CarbonImmutable::parse($ym.'-01'));

            $settlement = new MonthSettlement([
                'month' => $ym.'-01',
                'strict' => $r['strict'],
                'keeper_id' => $workspace->cash_keeper_id,
                'cash_before' => $r['cash_before'],
                'withdrawals' => $r['withdrawals'],
                'surplus' => $r['surplus'],
                'cash_after' => $r['cash_after'],
                'deficit_after' => $r['deficit_after'],
                'snapshot' => $data + ['planning_closed_before' => $planningClosedBefore, 'closed_on' => CarbonImmutable::now()->toDateString(), 'closed_by_name' => (string) $by->name, 'goal_names' => collect($choices)->whereNotNull('goal')->mapWithKeys(fn ($c) => ['goal:'.$c['goal']->public_id => (string) $c['goal']->name])->all()],
                'closed_by' => $by->id,
                'closed_at' => now(),
            ]);
            $settlement->workspace_id = $workspace->id;
            $settlement->save();

            $ids = $this->split->everyone($workspace)->pluck('id', 'public_id');
            foreach ($r['members'] as $pid => $m) {
                $settlement->members()->create(['user_id' => $ids[$pid]] + array_intersect_key($m, array_flip(MonthSettlementMember::AMOUNTS)));
            }

            // What is handed out of the surplus: one withdrawal per choice.
            foreach ($choices as $choice) {
                $this->record($workspace, $by, $ym, $choice, $settlement, __('household.settlement.goal_note', ['month' => Format::month($ym.'-01')]));
            }

            app(PlanningService::class)->closeMonth($workspace, CarbonImmutable::parse($ym.'-01'), $by);
            if ($planningClosedBefore) {
                // The month was already closed (and its recap sent) without the
                // settlement: send the recap again, now with who pays whom.
                app(MonthRecapMailer::class)->monthClosed($workspace, CarbonImmutable::parse($ym.'-01'), $by);
            }

            return $settlement;
        });
    }

    /** "Paid": the transfers of the report were made. */
    public function markSettled(MonthSettlement $settlement, User $by): void
    {
        $settlement->forceFill(['settled_at' => now(), 'settled_by' => $by->id])->save();
    }

    /** Reopens the last closed month (its transactions can be changed again). */
    public function reopen(Workspace $workspace, MonthSettlement $settlement): void
    {
        DB::transaction(function () use ($workspace, $settlement) {
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->first();
            $ym = $settlement->month->format('Y-m');
            if (MonthSettlement::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('month', '>', $ym.'-01')->exists()) {
                throw ValidationException::withMessages(['month' => __('household.settlement.errors.reopen_last_only')]);
            }
            if (CashWithdrawal::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('at_closing', false)->whereDate('month', Months::add($ym, 1).'-01')->exists()) {
                throw ValidationException::withMessages(['month' => __('household.settlement.errors.reopen_withdrawals')]);
            }
            $handedOut = CashWithdrawal::query()->withoutGlobalScopes()->where('month_settlement_id', $settlement->id)->get();
            foreach ($handedOut as $w) {
                if ($w->goal_movement_id) {
                    GoalMovement::query()->withoutGlobalScopes()->whereKey($w->goal_movement_id)->first()?->delete();
                }
                $w->delete();
            }
            // The planning month was closed by this closing: open it again too,
            // or every change would still ask "reopen / save anyway".
            if (! ($settlement->snapshot['planning_closed_before'] ?? false)) {
                app(PlanningService::class)->reopenMonth($workspace, CarbonImmutable::parse($ym.'-01'));
            }
            $settlement->delete();
        });
    }

    /**
     * The cash box now: what the last closing left, minus what was taken
     * out since, and the month those withdrawals count in.
     *
     * @return array{amount: string, month: ?string, keeper: ?int}
     */
    public function cash(Workspace $workspace): array
    {
        $last = MonthSettlement::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->orderByDesc('month')->first();
        if (! $last) {
            return ['amount' => '0.00', 'month' => null, 'keeper' => $workspace->cash_keeper_id];
        }
        $next = Months::add($last->month->format('Y-m'), 1);
        $taken = (string) CashWithdrawal::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
            ->where('at_closing', false)->whereDate('month', $next.'-01')->sum('amount');

        return ['amount' => Settlement::str(Settlement::cents(Dec::normalize($last->cash_after)) - Settlement::cents(Dec::normalize($taken))), 'month' => $next, 'keeper' => $last->keeper_id];
    }

    /**
     * Takes money out of the cash box between two closings (shared by
     * percentages, or to a goal).
     *
     * @param  array{type: string, amount: string, goal?: string, percents?: array<string, string>, label?: string}  $choice
     */
    public function withdraw(Workspace $workspace, User $by, array $choice): CashWithdrawal
    {
        return DB::transaction(function () use ($workspace, $by, $choice) {
            Workspace::query()->whereKey($workspace->id)->lockForUpdate()->first();
            $cash = $this->cash($workspace);
            if ($cash['month'] === null) {
                throw ValidationException::withMessages(['amount' => __('household.settlement.errors.no_cash')]);
            }
            $amount = $this->amount($choice['amount'] ?? '');
            if (Settlement::cents($amount) > Settlement::cents($cash['amount'])) {
                throw ValidationException::withMessages(['amount' => __('household.settlement.errors.too_much', ['amount' => Format::money($cash['amount'], $workspace->currency)])]);
            }
            [$parsed] = $this->choices($workspace, $cash['month'], [['amount' => $amount] + $choice]);

            return $this->record($workspace, $by, $cash['month'], $parsed, null, __('household.settlement.goal_note_cash'));
        });
    }

    /** Cancels a withdrawal made between two closings (not yet counted by a closing). */
    public function cancelWithdrawal(Workspace $workspace, CashWithdrawal $w): void
    {
        if ($w->at_closing || $this->closedMonth($workspace, $w->month->format('Y-m'))) {
            throw ValidationException::withMessages(['amount' => __('household.settlement.errors.withdrawal_closed')]);
        }
        DB::transaction(function () use ($w) {
            if ($w->goal_movement_id) {
                GoalMovement::query()->withoutGlobalScopes()->whereKey($w->goal_movement_id)->first()?->delete();
            }
            $w->delete();
        });
    }

    /** @return Collection<int, MonthSettlement> closed months, most recent first */
    public function history(Workspace $workspace): Collection
    {
        return MonthSettlement::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->orderByDesc('month')->get();
    }

    public function closedMonth(Workspace $workspace, string $ym): ?MonthSettlement
    {
        return MonthSettlement::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereDate('month', $ym.'-01')->first();
    }

    /** True when the date's month is closed in the space: its transactions are locked. */
    public static function isLocked(int $workspaceId, string $date): bool
    {
        return MonthSettlement::query()->withoutGlobalScopes()->where('workspace_id', $workspaceId)
            ->whereDate('month', substr($date, 0, 7).'-01')->exists();
    }

    /** A month can be closed from its last day on. */
    public function lastClosableMonth(): string
    {
        $today = CarbonImmutable::today();

        return $today->isLastOfMonth() ? $today->format('Y-m') : $today->subMonthNoOverflow()->format('Y-m');
    }

    private function lastClosedBefore(Workspace $workspace, string $ym): ?MonthSettlement
    {
        return MonthSettlement::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
            ->where('month', '<', $ym.'-01')->orderByDesc('month')->first();
    }

    /**
     * Validates the choices for money taken out of the cash box: an amount
     * shared by percentages between the month's members, or put into a goal.
     *
     * @param  list<array<string, mixed>>  $raw
     * @return list<array{type: string, amount: string, label: string, goal: ?Goal, percents: array<string, string>}>
     */
    private function choices(Workspace $workspace, string $ym, array $raw): array
    {
        $members = $this->split->membersAt($workspace, $ym)->pluck('public_id')->all();
        $out = [];
        foreach (array_values($raw) as $i => $c) {
            $amount = $this->amount((string) ($c['amount'] ?? ''), "hand_out.{$i}.amount");
            $label = mb_substr(trim((string) ($c['label'] ?? '')), 0, 120);
            if (($c['type'] ?? null) === 'goal') {
                $goal = Goal::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('public_id', (string) ($c['goal'] ?? ''))->first();
                if (! $goal) {
                    throw ValidationException::withMessages(["hand_out.{$i}.goal" => __('household.settlement.errors.goal')]);
                }
                $out[] = ['type' => 'goal', 'amount' => $amount, 'label' => $label ?: (string) $goal->name, 'goal' => $goal, 'percents' => []];
            } elseif (($c['type'] ?? null) === 'share') {
                $percents = [];
                foreach ((array) ($c['percents'] ?? []) as $pid => $p) {
                    $p = trim(str_replace([',', '%', ' '], ['.', '', ''], (string) $p));
                    $percents[(string) $pid] = $p === '' ? '0' : $p;
                }
                if ($percents === [] || array_diff(array_keys($percents), $members) !== []) {
                    throw ValidationException::withMessages(["hand_out.{$i}.percents" => __('household.settlement.errors.percents')]);
                }
                try {
                    Settlement::withdrawalShares($amount, $percents);
                } catch (InvalidArgumentException|MathException) {
                    throw ValidationException::withMessages(["hand_out.{$i}.percents" => __('household.settlement.errors.percents')]);
                }
                $out[] = ['type' => 'share', 'amount' => $amount, 'label' => $label, 'goal' => null, 'percents' => $percents];
            } else {
                throw ValidationException::withMessages(["hand_out.{$i}.type" => __('household.settlement.errors.type')]);
            }
        }

        return $out;
    }

    /**
     * Engine allocations of the choices (a share becomes one allocation per member).
     *
     * @param  list<array{type: string, amount: string, label: string, goal: ?Goal, percents: array<string, string>}>  $choices
     * @return list<array{to: string, amount: string, label: string}>
     */
    private function allocations(array $choices): array
    {
        $out = [];
        foreach ($choices as $c) {
            if ($c['type'] === 'goal') {
                $out[] = ['to' => 'goal:'.$c['goal']->public_id, 'amount' => $c['amount'], 'label' => $c['label']];

                continue;
            }
            foreach (Settlement::withdrawalShares($c['amount'], $c['percents']) as $pid => $share) {
                if (Settlement::cents($share) > 0) {
                    $out[] = ['to' => $pid, 'amount' => $share, 'label' => $c['label']];
                }
            }
        }

        return $out;
    }

    /**
     * @param  array{type: string, amount: string, label: string, goal: ?Goal, percents: array<string, string>}  $choice
     */
    private function record(Workspace $workspace, User $by, string $ym, array $choice, ?MonthSettlement $settlement, string $goalNote): CashWithdrawal
    {
        $w = new CashWithdrawal([
            'month' => $ym.'-01',
            'at_closing' => $settlement !== null,
            'month_settlement_id' => $settlement?->id,
            'amount' => $choice['amount'],
            'label' => $choice['label'] ?: null,
            'created_by' => $by->id,
        ]);
        $w->workspace_id = $workspace->id;
        if ($choice['type'] === 'goal') {
            $movement = app(GoalService::class)->movement($workspace, $choice['goal'], $by, GoalMovement::CONTRIBUTION, $choice['amount'], CarbonImmutable::today()->toDateString(), $goalNote);
            $w->goal_id = $choice['goal']->id;
            $w->goal_movement_id = $movement->id;
            $w->save();

            return $w;
        }
        $w->save();
        $ids = $this->split->everyone($workspace)->pluck('id', 'public_id');
        foreach (Settlement::withdrawalShares($choice['amount'], $choice['percents']) as $pid => $share) {
            $w->shares()->create(['user_id' => $ids[$pid], 'percent' => $choice['percents'][$pid], 'amount' => $share]);
        }

        return $w;
    }

    private function amount(string $raw, string $field = 'amount'): string
    {
        $amount = Dec::parseUserAmount($raw, $field);
        if (Settlement::cents($amount) <= 0) {
            throw ValidationException::withMessages([$field => __('household.settlement.errors.amount')]);
        }

        return $amount;
    }
}
