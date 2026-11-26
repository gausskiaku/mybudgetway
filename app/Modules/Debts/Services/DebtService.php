<?php

namespace App\Modules\Debts\Services;

use App\Modules\Debts\Models\Debt;
use App\Modules\Debts\Models\DebtPayment;
use App\Modules\Engine\DebtMath;
use App\Modules\Engine\Support\M;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Debts between people. The remaining balance (amount − repayments) and the
 * "overdue" state are always computed, never stored.
 *
 * Effect on the balance (read by LedgerReader, never counted as income or
 * spending):
 *  - borrowing (i_owe, money received now)  +amount on started_on
 *  - lending (owed_to_me, money given now)  −amount on started_on
 *  - repaying what I owe                    −payment
 *  - being repaid                           +payment
 * A debt that existed before (affects_balance = false) only counts its
 * repayments.
 */
class DebtService
{
    private static ?bool $installed = null;

    /**
     * False until the debts migration has run (a deployment can put the code
     * online before the database is migrated): every reader skips debts then.
     */
    public static function installed(): bool
    {
        return self::$installed ??= Schema::hasTable('debts') && Schema::hasTable('debt_payments');
    }

    public static function forgetInstalled(): void
    {
        self::$installed = null;
    }

    /**
     * What has been repaid on what was borrowed (principal): repayments minus
     * their interest part. Interest never lowers what is left to repay.
     */
    public function paid(Debt $debt): string
    {
        $q = DebtPayment::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)->getQuery();
        if (! Installed::debtPlans()) {
            return Dec::sum($q);
        }

        return Dec::normalize($q->selectRaw('COALESCE(SUM(amount - interest), 0) as t')->value('t'));
    }

    /** Interest paid so far (part of the repayments). */
    public function interestPaid(Debt $debt): string
    {
        if (! Installed::debtPlans()) {
            return '0.00';
        }

        return Dec::sum(DebtPayment::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)->getQuery(), 'interest');
    }

    /** Everything paid (principal and interest). */
    public function paidTotal(Debt $debt): string
    {
        return Dec::sum(DebtPayment::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)->getQuery());
    }

    /**
     * Interest due on a repayment typed by hand: annual rate × days since the
     * previous repayment (or the start of the debt) ÷ 365, on what is left.
     */
    public function suggestedInterest(Workspace $workspace, Debt $debt, string $date): string
    {
        if (! Installed::debtPlans() || $debt->interest_rate === null) {
            return '0.00';
        }
        $cur = $workspace->currency;
        $remaining = M::of((string) $debt->amount, $cur)->minus(M::of($this->paid($debt), $cur));
        $last = DebtPayment::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)->where('paid_on', '<=', $date)->max('paid_on');
        $from = $last ? CarbonImmutable::parse($last) : $debt->started_on;
        $days = (int) max(0, $from->diffInDays(CarbonImmutable::parse($date)));

        return DebtMath::dailyInterest(M::str($remaining), (string) $debt->interest_rate, $days, $cur);
    }

    /**
     * @return array{debt: Debt, cancelled: string, paid: string, remaining: string, progress_pct: string, state: string, overdue: bool, days_overdue: int, days_left: int|null}
     */
    public function summary(Debt $debt, Workspace $workspace, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $cur = $workspace->currency;
        $amount = M::of((string) $debt->amount, $cur);
        $paid = M::of($this->paid($debt), $cur);
        $remaining = $amount->minus($paid);
        if ($remaining->isNegative()) {
            $remaining = M::zero($cur);
        }

        $open = $debt->status === Debt::OPEN && $remaining->isPositive();
        $overdue = $open && $debt->due_date !== null && $debt->due_date->lt($today);

        return [
            'debt' => $debt,
            // Forgiven part of a cancelled debt (no money moved).
            'cancelled' => $debt->status === Debt::CANCELLED ? M::str($remaining) : '0.00',
            'paid' => M::str($paid),
            'interest_paid' => $this->interestPaid($debt),
            'kind' => $debt->kindName(),
            'remaining' => M::str($remaining),
            'progress_pct' => M::percent($paid, $amount) ?? '0',
            'state' => $overdue ? 'overdue' : ($debt->status === Debt::OPEN && ! $remaining->isPositive() ? Debt::SETTLED : $debt->status),
            'overdue' => $overdue,
            'days_overdue' => $overdue ? (int) $debt->due_date->diffInDays($today) : 0,
            'days_left' => $open && $debt->due_date !== null && ! $overdue ? (int) $today->diffInDays($debt->due_date) : null,
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function summaries(Workspace $workspace): Collection
    {
        return Debt::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)
            ->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('person_name')->orderBy('id')
            ->get()->map(fn (Debt $d) => $this->summary($d, $workspace));
    }

    /**
     * Totals of the open debts in each direction.
     *
     * @param  Collection<int, array<string, mixed>>|null  $summaries
     * @return array{i_owe: string, owed_to_me: string, net: string, overdue_i_owe: int, overdue_owed_to_me: int, open: int}
     */
    public function totals(Workspace $workspace, ?Collection $summaries = null): array
    {
        $cur = $workspace->currency;
        $summaries ??= $this->summaries($workspace);
        $owe = M::zero($cur);
        $owed = M::zero($cur);
        $out = ['overdue_i_owe' => 0, 'overdue_owed_to_me' => 0, 'open' => 0];
        foreach ($summaries as $s) {
            if (! in_array($s['state'], [Debt::OPEN, 'overdue'], true)) {
                continue;
            }
            $out['open']++;
            $r = M::of($s['remaining'], $cur);
            if ($s['debt']->iOwe()) {
                $owe = $owe->plus($r);
                $out['overdue_i_owe'] += $s['overdue'] ? 1 : 0;
            } else {
                $owed = $owed->plus($r);
                $out['overdue_owed_to_me'] += $s['overdue'] ? 1 : 0;
            }
        }

        return ['i_owe' => M::str($owe), 'owed_to_me' => M::str($owed), 'net' => M::str($owed->minus($owe))] + $out;
    }

    /**
     * @param  array<string, mixed>  $data  validated
     */
    public function create(Workspace $workspace, User $by, array $data): Debt
    {
        $affects = (bool) ($data['affects_balance'] ?? true);
        $this->assertNotBeforeStart($workspace, $data['started_on'], $affects, 'started_on');

        $debt = new Debt([
            'direction' => $data['direction'],
            'person_name' => $data['person_name'],
            'amount' => $data['amount'],
            'started_on' => $data['started_on'],
            'due_date' => $data['due_date'] ?? null,
            'affects_balance' => $affects,
            'status' => Debt::OPEN,
            'note' => $data['note'] ?? null,
            'created_by' => $by->id,
        ]);
        $debt->workspace_id = $workspace->id;
        $this->fillPlan($debt, $data);
        $debt->save();

        return $debt;
    }

    /**
     * @param  array<string, mixed>  $data  validated
     */
    public function update(Workspace $workspace, Debt $debt, array $data): Debt
    {
        return DB::transaction(function () use ($workspace, $debt, $data) {
            $paid = M::of($this->paid($debt), $workspace->currency);
            if (M::of($data['amount'], $workspace->currency)->isLessThan($paid)) {
                throw ValidationException::withMessages(['amount' => __('debts.errors.amount_below_paid', [
                    'amount' => Format::money(M::str($paid), $workspace->currency),
                ])]);
            }
            $affects = (bool) ($data['affects_balance'] ?? $debt->affects_balance);
            $this->assertNotBeforeStart($workspace, $data['started_on'], $affects, 'started_on');
            $first = DebtPayment::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)->min('paid_on');
            if ($first !== null && CarbonImmutable::parse($data['started_on'])->gt(CarbonImmutable::parse($first))) {
                throw ValidationException::withMessages(['started_on' => __('debts.errors.start_after_payment')]);
            }

            if (! empty($data['direction']) && $data['direction'] !== $debt->direction) {
                if ($first !== null) {
                    throw ValidationException::withMessages(['direction' => __('debts.errors.direction_with_payments')]);
                }
                $debt->direction = $data['direction'];
            }
            $before = [$debt->started_on->toDateString(), (bool) $debt->affects_balance];
            $debt->fill([
                'person_name' => $data['person_name'],
                'amount' => $data['amount'],
                'started_on' => $data['started_on'],
                'due_date' => $data['due_date'] ?? null,
                'affects_balance' => $affects,
                'note' => $data['note'] ?? null,
            ]);
            $this->fillPlan($debt, $data);
            $touched = $debt->isDirty(['amount', 'started_on', 'affects_balance', 'direction']);
            $debt->save();
            $this->syncStatus($workspace, $debt);
            if ($touched && ($before[1] || $debt->affects_balance)) {
                $this->flagClosedMonths($workspace, [$before[0], $debt->started_on->toDateString()]);
            }

            return $debt;
        });
    }

    /**
     * @param  string|null  $interest  interest part of the repayment; null: computed from the rate (0 without rate)
     */
    public function addPayment(Workspace $workspace, Debt $debt, User $by, string $amount, string $date, ?string $note = null, ?string $interest = null, ?int $scheduleId = null, ?string $scheduledOn = null): DebtPayment
    {
        return DB::transaction(function () use ($workspace, $debt, $by, $amount, $date, $note, $interest, $scheduleId, $scheduledOn) {
            // Lock the debt row: two repayments sent together cannot both pass the check.
            Debt::query()->withoutGlobalScope('workspace')->whereKey($debt->id)->lockForUpdate()->first();
            $debt->refresh();
            if ($debt->status === Debt::CANCELLED) {
                throw ValidationException::withMessages(['amount' => __('debts.errors.cancelled')]);
            }
            $cur = $workspace->currency;
            $remaining = M::of((string) $debt->amount, $cur)->minus(M::of($this->paid($debt), $cur));
            $plans = Installed::debtPlans();
            $interest = $plans ? ($interest ?? $this->suggestedInterest($workspace, $debt, $date)) : '0.00';
            if (M::of($interest, $cur)->isNegative() || M::of($interest, $cur)->isGreaterThan(M::of($amount, $cur))) {
                throw ValidationException::withMessages(['interest' => __('debts.errors.interest')]);
            }
            // Only the principal part lowers what is left to repay.
            if (M::of($amount, $cur)->minus(M::of($interest, $cur))->isGreaterThan($remaining)) {
                throw ValidationException::withMessages(['amount' => __('debts.errors.too_much', [
                    'amount' => Format::money(M::str(($remaining->isNegative() ? M::zero($cur) : $remaining)->plus(M::of($interest, $cur))), $cur),
                ])]);
            }
            $day = CarbonImmutable::parse($date);
            if ($day->lt($debt->started_on)) {
                throw ValidationException::withMessages(['paid_on' => __('debts.errors.before_debt', ['date' => Format::date($debt->started_on)])]);
            }
            $this->assertNotBeforeStart($workspace, $date, true, 'paid_on');

            $payment = new DebtPayment([
                'debt_id' => $debt->id,
                'amount' => $amount,
                'paid_on' => $date,
                'note' => $note,
                'created_by' => $by->id,
            ] + ($plans ? ['interest' => $interest, 'debt_schedule_id' => $scheduleId, 'scheduled_on' => $scheduledOn] : []));
            $payment->workspace_id = $workspace->id;
            $payment->save();
            $this->syncStatus($workspace, $debt);
            $this->flagClosedMonths($workspace, [$date]);

            return $payment;
        });
    }

    public function deletePayment(Workspace $workspace, Debt $debt, DebtPayment $payment): void
    {
        DB::transaction(function () use ($workspace, $debt, $payment) {
            $payment->delete();
            $this->syncStatus($workspace, $debt);
            $this->flagClosedMonths($workspace, [$payment->paid_on->toDateString()]);
        });
    }

    /**
     * cancelled: the rest is forgiven (no money moves). open: back to normal.
     */
    public function setStatus(Workspace $workspace, Debt $debt, string $status): void
    {
        if (! in_array($status, [Debt::OPEN, Debt::CANCELLED], true)) {
            throw ValidationException::withMessages(['status' => __('debts.errors.status')]);
        }
        $debt->forceFill(['status' => $status, 'settled_at' => $status === Debt::CANCELLED ? now() : null])->save();
        if ($status === Debt::OPEN) {
            $this->syncStatus($workspace, $debt);
        }
    }

    /**
     * open ↔ settled follows the remaining balance; cancelled stays cancelled.
     */
    public function syncStatus(Workspace $workspace, Debt $debt): void
    {
        if ($debt->status === Debt::CANCELLED) {
            return;
        }
        $cur = $workspace->currency;
        $settled = ! M::of((string) $debt->amount, $cur)->minus(M::of($this->paid($debt), $cur))->isPositive();
        $status = $settled ? Debt::SETTLED : Debt::OPEN;
        // Settled on the day of the last repayment (not the day it was typed in).
        $last = $settled ? DebtPayment::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)->max('paid_on') : null;
        $settledAt = $settled ? ($last ? CarbonImmutable::parse($last) : now()) : null;
        if ($debt->status !== $status || ($settled && ! $debt->settled_at?->isSameDay($settledAt))) {
            $debt->forceFill(['status' => $status, 'settled_at' => $settledAt])->save();
        }
    }

    public function delete(Workspace $workspace, Debt $debt): void
    {
        $dates = DebtPayment::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)->pluck('paid_on')->map(fn ($d) => (string) $d)->all();
        if ($debt->affects_balance) {
            $dates[] = $debt->started_on->toDateString();
        }
        $debt->delete();
        $this->flagClosedMonths($workspace, $dates);
    }

    /**
     * Type, annual rate and minimum payment (once the columns exist).
     *
     * @param  array<string, mixed>  $data
     */
    private function fillPlan(Debt $debt, array $data): void
    {
        if (! Installed::debtPlans()) {
            return;
        }
        if (array_key_exists('kind', $data)) {
            $debt->kind = in_array($data['kind'], Debt::KINDS, true) ? $data['kind'] : 'personal';
        }
        if (array_key_exists('interest_rate', $data)) {
            $debt->interest_rate = $data['interest_rate'];
        }
        if (array_key_exists('minimum_payment', $data)) {
            $debt->minimum_payment = $data['minimum_payment'];
        }
    }

    /**
     * A change in a closed month never goes unnoticed: the month is marked
     * "to review", as for a transaction saved in a closed month.
     *
     * @param  list<string>  $dates
     */
    private function flagClosedMonths(Workspace $workspace, array $dates): void
    {
        $months = array_values(array_unique(array_map(fn ($d) => CarbonImmutable::parse($d)->startOfMonth()->toDateString(), $dates)));
        if ($months === []) {
            return;
        }
        MonthClosure::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
            ->whereIn(DB::raw('DATE(month)'), $months)->update(['needs_review' => true]);
    }

    private function assertNotBeforeStart(Workspace $workspace, string $date, bool $touchesBalance, string $field): void
    {
        if ($touchesBalance && CarbonImmutable::parse($date)->lt($workspace->startMonth())) {
            throw ValidationException::withMessages([$field => __('debts.errors.before_start', [
                'month' => Format::month($workspace->startMonth()),
            ])]);
        }
    }
}
