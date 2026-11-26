<?php

namespace App\Modules\Debts\Services;

use App\Modules\Debts\Models\Debt;
use App\Modules\Debts\Models\DebtPayment;
use App\Modules\Debts\Models\DebtSchedule;
use App\Modules\Engine\DebtMath;
use App\Modules\Engine\Support\M;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Planned recurring repayments of a debt.
 *
 *  - Occurrences before today are "confirmed" (a repayment was recorded for
 *    them) or "due" (not done yet: still expected, in the current month).
 *  - From the remaining principal, the occurrences still to come are
 *    amortized (interest per period from the annual rate); the last one is
 *    smaller, and the schedule stops when the debt is repaid. This gives the
 *    estimated end date and the interest still to pay.
 *  - The plan counts every occurrence; the projected balance counts what is
 *    still to pay. Repayments are debt flows, never spending.
 */
class DebtScheduleService
{
    public function __construct(private DebtService $debts) {}

    /** The schedule in force today (one per debt; earlier ones keep the past). */
    public function active(Debt $debt, ?CarbonImmutable $today = null): ?DebtSchedule
    {
        if (! Installed::debtPlans()) {
            return null;
        }
        $today ??= CarbonImmutable::today();

        return DebtSchedule::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)->whereNull('paused_at')
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today->toDateString()))
            ->latest('starts_on')->latest('id')->first();
    }

    /**
     * Every plan of the debt, oldest first: a change closes the old plan the
     * day before and opens a new one, so the plan of past months never changes.
     *
     * @return Collection<int, DebtSchedule>
     */
    public function schedules(Debt $debt)
    {
        return DebtSchedule::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)->whereNull('paused_at')
            ->orderBy('starts_on')->orderBy('id')->get();
    }

    /**
     * @param  array{amount: string, frequency: string, day: ?int, starts_on: string, ends_on: ?string}  $data
     */
    public function save(Workspace $workspace, Debt $debt, User $by, array $data): DebtSchedule
    {
        if (CarbonImmutable::parse($data['starts_on'])->lt($debt->started_on)) {
            throw ValidationException::withMessages(['starts_on' => __('debts.errors.before_debt', ['date' => Format::date($debt->started_on)])]);
        }

        return DB::transaction(function () use ($workspace, $debt, $by, $data) {
            $today = CarbonImmutable::today();
            $current = $this->active($debt);
            $startsOn = CarbonImmutable::parse($data['starts_on']);
            $attributes = [
                'amount' => $data['amount'],
                'frequency' => $data['frequency'],
                'day' => in_array($data['frequency'], ['weekly', 'biweekly'], true) ? null : ($data['day'] ?? $startsOn->day),
                'ends_on' => $data['ends_on'] ?? null,
            ];
            if ($current && $current->starts_on->lt($today)) {
                // Already running: the change applies from today (or the new start), never to the past.
                $from = $startsOn->max($today);
                $current->forceFill(['ends_on' => $from->subDay()->toDateString()])->save();
                $schedule = new DebtSchedule(['debt_id' => $debt->id, 'created_by' => $by->id, 'starts_on' => $from->toDateString()] + $attributes);
            } else {
                $schedule = $current ?? new DebtSchedule(['debt_id' => $debt->id, 'created_by' => $by->id]);
                $schedule->fill(['starts_on' => $startsOn->toDateString()] + $attributes);
            }
            $schedule->workspace_id = $workspace->id;
            $schedule->save();
            $this->flagClosedMonths($workspace, $schedule->starts_on);

            return $schedule;
        });
    }

    /**
     * Stops from today: the occurrences before today stay in the plan. A plan
     * that has not started yet is simply removed.
     */
    public function stop(Workspace $workspace, DebtSchedule $schedule): void
    {
        $today = CarbonImmutable::today();
        if ($schedule->starts_on->lt($today)) {
            $schedule->forceFill(['ends_on' => $today->subDay()->toDateString()])->save();
        } else {
            $schedule->forceFill(['paused_at' => now()])->save();
        }
        $this->flagClosedMonths($workspace, $today);
    }

    /**
     * Dates of the occurrences between two days (Y-m-d, inclusive).
     *
     * @return list<string>
     */
    public function dates(DebtSchedule $s, string $from, string $to): array
    {
        $end = $s->ends_on ? min($to, $s->ends_on->toDateString()) : $to;
        $out = [];
        $start = $s->starts_on;
        if (in_array($s->frequency, ['weekly', 'biweekly'], true)) {
            $step = $s->frequency === 'weekly' ? 7 : 14;
            for ($d = $start; $d->toDateString() <= $end; $d = $d->addDays($step)) {
                if ($d->toDateString() >= $from) {
                    $out[] = $d->toDateString();
                }
            }

            return $out;
        }
        $months = ['monthly' => 1, 'quarterly' => 3, 'yearly' => 12][$s->frequency] ?? 1;
        $day = $s->day ?: $start->day;
        for ($i = 0; $i < 1200; $i++) {
            $month = $start->startOfMonth()->addMonthsNoOverflow($i * $months);
            $d = $month->setDay(min($day, $month->daysInMonth));
            if ($d->lt($start)) {
                continue;
            }
            if ($d->toDateString() > $end) {
                break;
            }
            if ($d->toDateString() >= $from) {
                $out[] = $d->toDateString();
            }
        }

        return $out;
    }

    /**
     * Every occurrence of the debt's schedule, with its status and amount,
     * and the estimated end of the debt.
     *
     * @return array{schedule: ?DebtSchedule, occurrences: list<array{date: string, amount: string, interest: string, principal: string, status: string}>, end_date: ?string, never_ends: bool, remaining_interest: string, monthly: string}
     */
    public function forecast(Workspace $workspace, Debt $debt, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $cur = $workspace->currency;
        $empty = ['schedule' => null, 'occurrences' => [], 'end_date' => null, 'never_ends' => false, 'remaining_interest' => '0.00', 'monthly' => '0.00'];
        if (! Installed::debtPlans()) {
            return $empty;
        }
        $all = $this->schedules($debt);
        if ($all->isEmpty()) {
            return $empty;
        }
        $s = $this->active($debt, $today);
        $rate = $debt->interest_rate !== null ? (string) $debt->interest_rate : null;

        $confirmed = DebtPayment::query()->withoutGlobalScope('workspace')->where('debt_id', $debt->id)
            ->whereNotNull('debt_schedule_id')->whereNotNull('scheduled_on')->get(['debt_schedule_id', 'scheduled_on'])
            ->mapWithKeys(fn ($p) => [$p->debt_schedule_id.'|'.substr((string) $p->scheduled_on, 0, 10) => true])->all();

        $from = max($debt->started_on->toDateString(), $workspace->startMonth()->toDateString());
        $open = $debt->status === Debt::OPEN;
        $settledOn = $debt->settled_at?->toDateString();
        // Far enough for the end date (50 years at most).
        $horizon = $today->addYears(50)->toDateString();

        $occurrences = [];
        $remaining = M::of((string) $debt->amount, $cur)->minus(M::of($this->debts->paid($debt), $cur));
        $interestLeft = M::zero($cur);
        $neverEnds = false;
        $last = null;
        $count = 0;
        // Occurrences of every plan, in date order (each with its own amount and frequency).
        $dates = [];
        foreach ($all as $plan) {
            foreach ($this->dates($plan, max($from, $plan->starts_on->toDateString()), $horizon) as $d) {
                $dates[] = [$d, $plan];
            }
        }
        usort($dates, fn ($a, $b) => [$a[0], $a[1]->id] <=> [$b[0], $b[1]->id]);
        foreach ($dates as [$date, $plan]) {
            $nominal = M::of((string) $plan->amount, $cur);
            $ppy = DebtMath::periodsPerYear($plan->frequency);
            if (isset($confirmed[$plan->id.'|'.$date])) {
                $occurrences[] = ['date' => $date, 'schedule' => $plan->id, 'amount' => M::str($nominal), 'interest' => '0.00', 'principal' => M::str($nominal), 'status' => 'confirmed'];

                continue;
            }
            if (! $open) {
                // Repaid or cancelled: the plan stops on that day.
                if ($settledOn !== null && $date <= $settledOn && $date < $today->toDateString()) {
                    $occurrences[] = ['date' => $date, 'schedule' => $plan->id, 'amount' => M::str($nominal), 'interest' => '0.00', 'principal' => M::str($nominal), 'status' => 'skipped'];
                }

                continue;
            }
            if (! $remaining->isPositive() || $count >= DebtMath::MAX_PERIODS) {
                break;
            }
            $interest = DebtMath::periodInterest($remaining, $rate, $ppy);
            if (! $nominal->isGreaterThan($interest)) {
                $neverEnds = true;
                break;
            }
            $due = $remaining->plus($interest);
            $amount = $nominal->isGreaterThan($due) ? $due : $nominal;
            $remaining = $due->minus($amount);
            $interestLeft = $interestLeft->plus($interest);
            $occurrences[] = [
                'date' => $date,
                'schedule' => $plan->id,
                'amount' => M::str($amount),
                'interest' => M::str($interest),
                'principal' => M::str($amount->minus($interest)),
                'status' => $date < $today->toDateString() ? 'due' : 'planned',
            ];
            $last = $date;
            $count++;
        }

        return [
            'schedule' => $s,
            'occurrences' => $occurrences,
            'end_date' => $open && ! $neverEnds && ! $remaining->isPositive() ? $last : null,
            'never_ends' => $open && ($neverEnds || $remaining->isPositive()),
            'remaining_interest' => M::str($interestLeft),
            'monthly' => $s ? self::monthlyEquivalent((string) $s->amount, $s->frequency, $cur) : '0.00',
        ];
    }

    /**
     * Schedule amount per month: amount × periods per year ÷ 12 (half up).
     */
    public static function monthlyEquivalent(string $amount, string $frequency, string $currency): string
    {
        return M::str(M::of(BigDecimal::of($amount)->multipliedBy(DebtMath::periodsPerYear($frequency))->dividedBy(12, 2, RoundingMode::HALF_UP), $currency));
    }

    /**
     * What the engine needs, by month, for the debts I owe (signed: what I
     * repay is negative). Repayments planned by someone who owes me are shown
     * on the debt but never counted in advance (prudence, as for due dates):
     * they reach the balances when they are received.
     *  planned           every occurrence (confirmed and missed ones at their
     *                    scheduled amount, the next ones amortized)
     *  scheduled_actual  repayments that confirm an occurrence, by payment date
     *  due               occurrences not done yet up to the end of the
     *                    current month (projected balance of the current month)
     *  debt_ids          debts with a schedule (their due date is not counted twice)
     *
     * @return array{planned: array<string, string>, scheduled_actual: array<string, string>, due: array<string, string>, debt_ids: list<int>}
     */
    public function engineFlows(Workspace $workspace, string $startDate, string $endDate, CarbonImmutable $today): array
    {
        $out = ['planned' => [], 'scheduled_actual' => [], 'due' => [], 'debt_ids' => []];
        if (! Installed::debtPlans()) {
            return $out;
        }
        $cur = $workspace->currency;
        $add = function (string $bucket, string $ym, string $amount) use (&$out, $cur) {
            $out[$bucket][$ym] = M::str(M::of($out[$bucket][$ym] ?? '0', $cur)->plus(M::of($amount, $cur)));
        };
        $endOfCurrent = $today->endOfMonth()->toDateString();

        $debtIds = DebtSchedule::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->whereNull('paused_at')->pluck('debt_id')->unique();
        foreach (Debt::query()->withoutGlobalScope('workspace')->whereIn('id', $debtIds)->where('direction', Debt::I_OWE)->get() as $debt) {
            $sign = '-';
            $out['debt_ids'][] = $debt->id;
            foreach ($this->forecast($workspace, $debt, $today)['occurrences'] as $o) {
                if ($o['date'] < $startDate || $o['date'] > $endDate || $o['status'] === 'skipped') {
                    continue;
                }
                $ym = substr($o['date'], 0, 7);
                $add('planned', $ym, $sign.$o['amount']);
                if (in_array($o['status'], ['due', 'planned'], true) && $o['date'] <= $endOfCurrent) {
                    $add('due', $today->format('Y-m'), $sign.$o['amount']);
                }
            }
        }

        $rows = DB::table('debt_payments as p')->join('debts as d', 'd.id', '=', 'p.debt_id')
            ->where('p.workspace_id', $workspace->id)->whereNotNull('p.debt_schedule_id')->where('d.direction', Debt::I_OWE)
            ->whereBetween('p.paid_on', [$startDate, $endDate])
            ->get(['p.paid_on', 'p.amount', 'd.direction']);
        foreach ($rows as $r) {
            $add('scheduled_actual', substr((string) $r->paid_on, 0, 7), ($r->direction === Debt::I_OWE ? '-' : '').$r->amount);
        }

        return $out;
    }

    /**
     * Confirms an occurrence as a real repayment. The interest part is the
     * interest of one period on what is left (same rule as the forecast).
     */
    /**
     * The occurrence a repayment typed by hand stands for: the oldest one not
     * done yet, dated no later than 15 days after the payment. Null when it
     * is an extra repayment.
     *
     * @return array{schedule: DebtSchedule, date: string}|null
     */
    public function matchOccurrence(Workspace $workspace, Debt $debt, string $paidOn): ?array
    {
        $limit = CarbonImmutable::parse($paidOn)->addDays(15)->toDateString();
        foreach ($this->forecast($workspace, $debt)['occurrences'] as $o) {
            if (in_array($o['status'], ['due', 'planned'], true)) {
                return $o['date'] <= $limit ? ['schedule' => DebtSchedule::query()->withoutGlobalScope('workspace')->findOrFail($o['schedule']), 'date' => $o['date']] : null;
            }
        }

        return null;
    }

    public function confirm(Workspace $workspace, Debt $debt, DebtSchedule $s, User $by, string $scheduledOn, string $amount, string $paidOn, ?string $interest = null, ?string $note = null): DebtPayment
    {
        $dates = $this->dates($s, $scheduledOn, $scheduledOn);
        if ($dates === []) {
            throw ValidationException::withMessages(['scheduled_on' => __('debts.errors.not_scheduled')]);
        }
        $exists = DebtPayment::query()->withoutGlobalScope('workspace')->where('debt_schedule_id', $s->id)->whereDate('scheduled_on', $scheduledOn)->exists();
        if ($exists) {
            throw ValidationException::withMessages(['scheduled_on' => __('debts.errors.already_confirmed')]);
        }
        $cur = $workspace->currency;
        if ($interest !== null) {
            return $this->debts->addPayment($workspace, $debt, $by, $amount, $paidOn, $note, $interest, $s->id, $scheduledOn);
        }
        $remaining = M::of((string) $debt->amount, $cur)->minus(M::of($this->debts->paid($debt), $cur));
        $interest = DebtMath::periodInterest($remaining, $debt->interest_rate !== null ? (string) $debt->interest_rate : null, DebtMath::periodsPerYear($s->frequency));
        if ($interest->isGreaterThan(M::of($amount, $cur))) {
            $interest = M::of($amount, $cur);
        }

        return $this->debts->addPayment($workspace, $debt, $by, $amount, $paidOn, $note, M::str($interest), $s->id, $scheduledOn);
    }

    /** A plan change can move balances of closed months: they are marked "to review". */
    private function flagClosedMonths(Workspace $workspace, CarbonImmutable $from): void
    {
        MonthClosure::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
            ->where('month', '>=', $from->startOfMonth()->toDateString())->update(['needs_review' => true]);
    }
}
