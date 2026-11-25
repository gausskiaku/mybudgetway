<?php

namespace App\Modules\Goals\Services;

use App\Modules\Engine\GoalMath;
use App\Modules\Engine\Support\M;
use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Models\GoalMovement;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Savings goals. A contribution moves money from the available balance to
 * the goal (it lowers the balance, it is not spending); a withdrawal moves
 * it back. The "initial" amount saved before using the app counts toward
 * the goal but never touches the balance.
 */
class GoalService
{
    public function __construct(private RecurringGenerator $generator) {}

    public function saved(Goal $goal): string
    {
        $base = GoalMovement::query()->withoutGlobalScope('workspace')->where('goal_id', $goal->id);

        $in = M::of(Dec::sum((clone $base)->whereIn('type', [GoalMovement::INITIAL, GoalMovement::CONTRIBUTION])), 'CAD');
        $out = M::of(Dec::sum((clone $base)->where('type', GoalMovement::WITHDRAWAL)), 'CAD');

        return M::str($in->minus($out));
    }

    /**
     * @return array<string, mixed> GoalMath summary + project figures
     */
    public function summary(Goal $goal, Workspace $workspace): array
    {
        $saved = $this->saved($goal);
        $math = GoalMath::summary(
            $workspace->currency,
            (string) $goal->target_amount,
            $saved,
            $goal->status === 'active' && $goal->monthly_amount ? (string) $goal->monthly_amount : null,
            now()->format('Y-m'),
            $goal->target_date?->format('Y-m'),
        );

        // Project budgets: line items and funding sources (optional).
        $cur = $workspace->currency;
        $itemsPlanned = M::of(Dec::sum($goal->items()->withoutGlobalScope('workspace')->getQuery(), 'planned_amount'), $cur);
        $itemsPaid = M::of(Dec::sum($goal->items()->withoutGlobalScope('workspace')->getQuery(), 'paid_amount'), $cur);
        $confirmed = M::of(Dec::sum($goal->fundingSources()->withoutGlobalScope('workspace')->where('status', 'confirmed')->getQuery()), $cur);
        $possible = M::of(Dec::sum($goal->fundingSources()->withoutGlobalScope('workspace')->where('status', 'possible')->getQuery()), $cur);

        $cost = $itemsPlanned->isZero() ? M::of((string) $goal->target_amount, $cur) : $itemsPlanned;
        $notFinanced = $cost->minus(M::of($saved, $cur))->minus($confirmed);
        if ($notFinanced->isNegative()) {
            $notFinanced = M::zero($cur);
        }

        return [
            'goal' => $goal,
            'math' => $math,
            'project' => [
                'cost' => M::str($cost),
                'items_planned' => M::str($itemsPlanned),
                'items_paid' => M::str($itemsPaid),
                // Sum of each item's overspending (paid above its planned amount).
                'over_budget' => Dec::normalize(DB::table('goal_items')->where('goal_id', $goal->id)
                    ->selectRaw('COALESCE(SUM(GREATEST(paid_amount - planned_amount, 0)), 0) as v')->value('v')),
                'funding_confirmed' => M::str($confirmed),
                'funding_possible' => M::str($possible),
                'not_financed' => M::str($notFinanced),
                'not_financed_if_possible' => M::str($notFinanced->minus($possible)->isNegative() ? M::zero($cur) : $notFinanced->minus($possible)),
            ],
        ];
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function summaries(Workspace $workspace, ?int $limit = null, bool $activeOnly = true): Collection
    {
        $query = Goal::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)
            ->when($activeOnly, fn ($q) => $q->where('status', 'active'))
            ->orderBy('priority')->orderBy('name');
        if ($limit) {
            $query->limit($limit);
        }

        return $query->get()->map(fn (Goal $g) => $this->summary($g, $workspace));
    }

    /**
     * @param  array<string, mixed>  $data  validated
     */
    public function create(Workspace $workspace, User $by, array $data): Goal
    {
        return DB::transaction(function () use ($workspace, $by, $data) {
            $goal = new Goal([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'target_amount' => $data['target_amount'],
                'target_date' => $data['target_date'] ?? null,
                'priority' => $data['priority'] ?? 2,
                'monthly_amount' => $data['monthly_amount'] ?? null,
                'status' => 'active',
                'type' => ($data['type'] ?? 'standard') === 'emergency' ? 'emergency' : 'standard',
                'cover_months' => ($data['type'] ?? null) === 'emergency' ? (int) ($data['cover_months'] ?? 3) : null,
            ]);
            $goal->workspace_id = $workspace->id;
            $goal->save();

            if (! empty($data['initial_amount']) && $data['initial_amount'] !== '0.00') {
                $this->movement($workspace, $goal, $by, GoalMovement::INITIAL, $data['initial_amount'], now()->toDateString());
            }

            $this->syncMonthlyPlan($workspace, $goal, $by);

            return $goal;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Workspace $workspace, Goal $goal, User $by, array $data): Goal
    {
        DB::transaction(function () use ($workspace, $goal, $by, $data) {
            $goal->fill([
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'target_amount' => $data['target_amount'],
                'target_date' => $data['target_date'] ?? null,
                'priority' => $data['priority'] ?? $goal->priority,
                'monthly_amount' => $data['monthly_amount'] ?? null,
            ]);
            $changedPlan = $goal->isDirty('monthly_amount');
            $goal->save();

            if ($changedPlan) {
                $this->syncMonthlyPlan($workspace, $goal, $by);
            }
        });

        return $goal;
    }

    public function setStatus(Workspace $workspace, Goal $goal, User $by, string $status): void
    {
        if (! in_array($status, Goal::STATUSES, true)) {
            throw ValidationException::withMessages(['status' => __('goals.errors.status')]);
        }
        DB::transaction(function () use ($workspace, $goal, $by, $status) {
            $goal->update(['status' => $status]);
            $this->syncMonthlyPlan($workspace, $goal, $by);
        });
    }

    public function movement(Workspace $workspace, Goal $goal, User $by, string $type, string $amount, string $date, ?string $note = null, ?int $memberId = null): GoalMovement
    {
        if ($type === GoalMovement::WITHDRAWAL) {
            $available = M::of($this->saved($goal), $workspace->currency);
            if (M::of($amount, $workspace->currency)->isGreaterThan($available)) {
                throw ValidationException::withMessages(['amount' => __('goals.errors.withdraw_too_much', [
                    'amount' => Format::money(M::str($available), $workspace->currency),
                ])]);
            }
        }
        if ($type !== GoalMovement::INITIAL && CarbonImmutable::parse($date)->lt($workspace->startMonth())) {
            throw ValidationException::withMessages(['occurred_on' => __('ledger.errors.before_start', [
                'month' => Format::month($workspace->startMonth()),
            ])]);
        }

        $m = new GoalMovement([
            'goal_id' => $goal->id,
            'type' => $type,
            'amount' => $amount,
            'occurred_on' => $date,
            'member_id' => $memberId,
            'note' => $note,
            'created_by' => $by->id,
        ]);
        $m->workspace_id = $workspace->id;
        $m->save();

        return $m;
    }

    /**
     * The monthly contribution plan is a recurring rule targeting the goal
     * (kind "savings"). Changing, pausing or completing the goal rebuilds
     * the future planned entries only.
     */
    public function syncMonthlyPlan(Workspace $workspace, Goal $goal, ?User $by = null): void
    {
        $nextMonth = CarbonImmutable::now()->startOfMonth();
        $rule = RecurringRule::query()->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspace->id)->where('kind', PlanEntry::SAVINGS)->where('goal_id', $goal->id)->first();

        $wanted = $goal->status === 'active' && $goal->monthly_amount && M::of((string) $goal->monthly_amount, $workspace->currency)->isPositive();

        if (! $wanted) {
            if ($rule) {
                // The current month keeps its plan; following months are cleared.
                $this->generator->deleteFuture($rule, $nextMonth->addMonth());
                $rule->forceFill(['paused_at' => now()])->save();
            }

            return;
        }

        if (! $rule) {
            $rule = new RecurringRule([
                'kind' => PlanEntry::SAVINGS,
                'goal_id' => $goal->id,
                'amount' => (string) $goal->monthly_amount,
                'frequency' => 'monthly',
                'interval' => 1,
                'anchor_date' => $nextMonth->max($workspace->startMonth())->toDateString(),
                'created_by' => $by?->id,
            ]);
            $rule->workspace_id = $workspace->id;
            $rule->save();
            $this->generator->generate($rule);

            return;
        }

        $rule->forceFill(['amount' => (string) $goal->monthly_amount, 'paused_at' => null])->save();
        $this->generator->regenerateFuture($rule, $nextMonth);
    }
}
