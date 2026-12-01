<?php

namespace App\Modules\Circles\Services;

use App\Modules\Circles\Models\Circle;
use App\Modules\Circles\Models\CircleMovement;
use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rotating savings circles. The engine receives their cash flows as a line of
 * their own: planned (the calendar), actual (what was confirmed) and due
 * (what the projection still expects).
 */
class CircleService
{
    /**
     * @param  array<string, mixed>  $data  validated, amounts parsed
     */
    public function create(Workspace $workspace, User $by, array $data): Circle
    {
        return DB::transaction(function () use ($workspace, $by, $data) {
            $circle = new Circle(collect($data)->except('rounds_done')->all() + ['status' => Circle::ACTIVE, 'created_by' => $by->id]);
            $circle->workspace_id = $workspace->id;
            $circle->save();

            // Turns already behind when the circle is entered: part of my position, not of the balance.
            foreach ($circle->turns() as $turn) {
                if ($turn['round'] <= (int) ($data['rounds_done'] ?? 0)) {
                    $this->record($workspace, $circle, $by, $turn['round'], $turn['type'], $turn['amount'], $turn['date']->toDateString(), counts: false);
                }
            }

            return $circle;
        });
    }

    public function confirm(Workspace $workspace, Circle $circle, User $by, int $round, string $type, ?string $amount = null, ?string $date = null): CircleMovement
    {
        $turn = collect($circle->turns())->first(fn ($t) => $t['round'] === $round && $t['type'] === $type);
        abort_unless($turn !== null, 404);
        $date ??= $turn['date']->min(CarbonImmutable::today())->toDateString();
        if (CarbonImmutable::parse($date)->lt($workspace->startMonth())) {
            throw ValidationException::withMessages(['occurred_on' => __('ledger.errors.before_start', ['month' => Format::month($workspace->startMonth())])]);
        }

        return DB::transaction(function () use ($workspace, $circle, $by, $round, $type, $amount, $date, $turn) {
            // Locked: a double tap cannot record the same turn twice.
            Circle::query()->withoutGlobalScopes()->lockForUpdate()->find($circle->id);
            $existing = CircleMovement::query()->withoutGlobalScopes()->where('circle_id', $circle->id)->where('round', $round)->where('type', $type)->first();

            return $existing ?? $this->record($workspace, $circle, $by, $round, $type, $amount ?? $turn['amount'], $date);
        });
    }

    /**
     * @return array<string, mixed> the circle with its turns and my position
     */
    public function summary(Circle $circle, Workspace $workspace): array
    {
        $cur = $workspace->currency;
        $today = CarbonImmutable::today();
        $movements = $this->movements($circle);
        $paid = M::zero($cur);
        $received = M::zero($cur);
        $toPay = M::zero($cur);
        $turns = [];
        $payout = M::of((string) $circle->payout, $cur);
        $reserve = M::of((string) $circle->contribution, $cur)->multipliedBy($circle->rounds - $circle->my_round);
        foreach ($circle->turns() as $turn) {
            $movement = $movements->get($turn['round'].':'.$turn['type']);
            if ($movement && $turn['type'] === CircleMovement::PAYOUT) {
                $received = $received->plus(M::of((string) $movement->amount, $cur));
            } elseif ($movement) {
                $paid = $paid->plus(M::of((string) $movement->amount, $cur));
            } elseif ($turn['type'] === CircleMovement::CONTRIBUTION) {
                $toPay = $toPay->plus(M::of($turn['amount'], $cur));
            }
            $turns[] = $turn + ['movement' => $movement, 'state' => match (true) {
                $movement !== null => 'done',
                $circle->status !== Circle::ACTIVE => 'cancelled',
                $turn['date']->lte($today) => 'late',
                default => 'upcoming',
            }];
        }

        return [
            'circle' => $circle,
            'turns' => $turns,
            'paid' => M::str($paid),
            'received' => M::str($received),
            'to_pay' => M::str($toPay),
            // Before the pot the group owes me what I paid; after it I owe the payments left,
            // whatever was really received. Recorded as lost: nothing is owed any more.
            'position' => M::str(match (true) {
                $circle->status === Circle::LOST => M::zero($cur),
                ! $received->isZero() => $toPay->negated(),
                default => $paid,
            }),
            'reserve' => M::str($reserve),
            'free' => M::str($payout->minus($reserve)->isNegative() ? M::zero($cur) : $payout->minus($reserve)),
            'next' => collect($turns)->first(fn ($t) => in_array($t['state'], ['late', 'upcoming'], true)),
            'payout_date' => $circle->dateOf($circle->my_round),
            'end_date' => $circle->dateOf($circle->rounds),
            'deletable' => ! $movements->contains(fn ($m) => $m->counts),
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function summaries(Workspace $workspace): Collection
    {
        if (! Installed::circles()) {
            return collect();
        }

        return Circle::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->orderBy('status')->orderBy('start_date')->get()
            ->map(fn (Circle $c) => $this->summary($c, $workspace));
    }

    /**
     * Turns to confirm today: those whose date has come.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function due(Workspace $workspace): Collection
    {
        return $this->summaries($workspace)->flatMap(fn ($s) => collect($s['turns'])
            ->where('state', 'late')->map(fn ($t) => $t + ['circle' => $s['circle']]))->sortBy('date')->values();
    }

    /**
     * Signed cash flows per month for the engine.
     *
     * @return array<string, array{planned: string, actual: string, due: string, reserve: string}>
     */
    public function engineFlows(Workspace $workspace, string $startDate, string $endDate, CarbonImmutable $today): array
    {
        if (! Installed::circles()) {
            return [];
        }
        $current = $today->format('Y-m');
        $flows = [];
        $add = function (string $ym, string $key, BigDecimal $amount) use (&$flows) {
            $flows[$ym][$key] = ($flows[$ym][$key] ?? BigDecimal::zero())->plus($amount);
        };
        $signed = fn (string $type, string $amount) => $type === CircleMovement::PAYOUT ? BigDecimal::of($amount) : BigDecimal::of($amount)->negated();

        foreach (Circle::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->get() as $circle) {
            $movements = $this->movements($circle);
            foreach ($movements as $m) {
                $date = $m->occurred_on->toDateString();
                if ($m->counts && $date >= $startDate && $date <= $endDate) {
                    $add(substr($date, 0, 7), 'actual', $signed($m->type, (string) $m->amount));
                }
            }
            foreach ($circle->turns() as $turn) {
                $date = $turn['date']->toDateString();
                $movement = $movements->get($turn['round'].':'.$turn['type']);
                if ($date < $startDate || $date > $endDate || ($movement && ! $movement->counts) || (! $movement && $circle->status !== Circle::ACTIVE)) {
                    continue;
                }
                $ym = substr($date, 0, 7);
                $amount = $signed($turn['type'], $turn['amount']);
                $add($ym, 'planned', $amount);
                // What is still to pay after the month of the pot is kept aside from it.
                $potMonth = $circle->dateOf($circle->my_round)->format('Y-m');
                $pot = $movements->get($circle->my_round.':'.CircleMovement::PAYOUT);
                if (($pot === null || $pot->counts) && $turn['type'] === CircleMovement::CONTRIBUTION && $ym > $potMonth && $potMonth.'-31' >= $startDate) {
                    $add($potMonth, 'reserve', $amount);
                    $add($ym, 'reserve', $amount->negated());
                }
                if (! $movement && $ym <= $current) {
                    $add($current, 'due', $amount);            // this month, or late: still expected now
                } elseif ($movement && $ym > $current) {
                    $add($ym, 'due', $amount->negated());      // confirmed early: not expected a second time
                }
            }
        }

        return collect($flows)->map(fn ($f) => collect(['planned', 'actual', 'due', 'reserve'])
            ->mapWithKeys(fn ($k) => [$k => (string) ($f[$k] ?? BigDecimal::zero())->toScale(2)])->all())->all();
    }

    /**
     * My position in each circle at the end of a month, for the net worth:
     * what the group owes me is an asset, what I owe it a liability.
     *
     * @return array{assets: string, liabilities: string}
     */
    public function netWorthAt(Workspace $workspace, string $ym): array
    {
        $assets = BigDecimal::zero();
        $liabilities = BigDecimal::zero();
        if (Installed::circles()) {
            $until = Months::lastDay($ym);
            foreach (Circle::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->where('status', '!=', Circle::LOST)->get() as $circle) {
                $movements = $this->movements($circle)->filter(fn (CircleMovement $m) => $m->occurred_on->toDateString() <= $until);
                if ($movements->contains('type', CircleMovement::PAYOUT)) {
                    $left = collect($circle->turns())->where('type', CircleMovement::CONTRIBUTION)
                        ->reject(fn ($t) => $movements->has($t['round'].':'.$t['type']))->count();
                    $liabilities = $liabilities->plus(BigDecimal::of($circle->contribution)->multipliedBy($left));
                } else {
                    $assets = $movements->reduce(fn (BigDecimal $c, CircleMovement $m) => $c->plus($m->amount), $assets);
                }
            }
        }

        return ['assets' => (string) $assets->toScale(2), 'liabilities' => (string) $liabilities->toScale(2)];
    }

    /**
     * @return Collection<string, CircleMovement> keyed "round:type"
     */
    private function movements(Circle $circle): Collection
    {
        return CircleMovement::query()->withoutGlobalScopes()->where('circle_id', $circle->id)->get()
            ->keyBy(fn (CircleMovement $m) => $m->round.':'.$m->type);
    }

    private function record(Workspace $workspace, Circle $circle, User $by, int $round, string $type, string $amount, string $date, bool $counts = true): CircleMovement
    {
        $m = new CircleMovement(['circle_id' => $circle->id, 'type' => $type, 'round' => $round, 'amount' => $amount, 'occurred_on' => $date, 'counts' => $counts, 'created_by' => $by->id]);
        $m->workspace_id = $workspace->id;
        $m->save();

        return $m;
    }
}
