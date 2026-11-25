<?php

namespace App\Modules\Planning\Services;

use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Creates a plan line in one step: the category / income source / savings
 * goal AND its planned amount — this month only, every month of the year,
 * or repeating every month (an open-ended recurring item). An existing line
 * with the same name is reused, never duplicated.
 */
class LineBuilder
{
    public const SCOPE_MONTH = 'month';

    public const SCOPE_YEAR = 'year';

    public const SCOPE_RECURRING = 'recurring';

    public function __construct(private PlanningService $planning, private RecurringGenerator $generator) {}

    /**
     * @param  array{type: string, name: string, system_key?: ?string, parent_id?: ?int, icon?: ?string, color?: ?string, essential?: bool, amount?: ?string, scope?: string, frequency?: string, month?: ?CarbonImmutable}  $line
     * @return array{model: Category|IncomeSource|Goal, created: bool}
     */
    public function add(Workspace $workspace, User $by, array $line): array
    {
        return DB::transaction(function () use ($workspace, $by, $line) {
            $month = ($line['month'] ?? CarbonImmutable::now())->startOfMonth()->max($workspace->startMonth());
            $amount = $line['amount'] ?? null;
            $hasAmount = $amount !== null && BigDecimal::of($amount)->isPositive();
            $scope = $line['scope'] ?? self::SCOPE_RECURRING;
            $memberId = $workspace->type === 'personal' ? $workspace->owner_id : null;

            [$model, $created] = match ($line['type']) {
                'income' => $this->incomeSource($line, $memberId),
                'savings' => $this->goal($workspace, $by, $line),
                default => $this->category($line),
            };

            if ($hasAmount) {
                // A subcategory is tracked on its own but planned on its parent line.
                $target = $model instanceof Category && $model->parent_id ? Category::query()->find($model->parent_id) : $model;
                $kind = match (true) {
                    $target instanceof IncomeSource => PlanEntry::INCOME,
                    $target instanceof Goal => PlanEntry::SAVINGS,
                    default => PlanEntry::EXPENSE,
                };

                if ($scope === self::SCOPE_RECURRING) {
                    $this->recurring($workspace, $by, $kind, $target, $memberId, $amount, $line['frequency'] ?? 'monthly', $month, $model !== $target ? $model->name : null);
                } else {
                    $months = $scope === self::SCOPE_YEAR
                        ? array_filter($this->planning->monthsForScope($month, PlanningService::SCOPE_YEAR), fn ($m) => $m->gte($workspace->startMonth()))
                        : [$month];
                    foreach ($months as $m) {
                        $current = $model !== $target ? $this->total($workspace, $kind, $target, $m) : '0';
                        $this->planning->setLineTotal($workspace, $target, $m, (string) BigDecimal::of($current)->plus($amount)->toScale(2), PlanningService::SCOPE_MONTH, $by);
                    }
                }
            }

            return ['model' => $model, 'created' => $created];
        });
    }

    /**
     * @return array{0: Category, 1: bool}
     */
    private function category(array $line): array
    {
        $existing = $this->findByName(Category::query()->where('kind', 'expense')->whereNull('archived_at'), $line);
        if ($existing) {
            return [$existing, false];
        }

        return [Category::create([
            'kind' => 'expense',
            'name' => mb_substr($line['name'], 0, 60),
            'system_key' => $line['system_key'] ?? null,
            'parent_id' => $line['parent_id'] ?? null,
            'icon' => in_array($line['icon'] ?? null, Category::ICONS, true) ? $line['icon'] : 'wallet',
            'color' => in_array($line['color'] ?? null, Category::COLORS, true) ? $line['color'] : Category::COLORS[0],
            'is_essential' => (bool) ($line['essential'] ?? false),
            'sort' => (int) Category::query()->max('sort') + 1,
        ]), true];
    }

    /**
     * @return array{0: IncomeSource, 1: bool}
     */
    private function incomeSource(array $line, ?int $memberId): array
    {
        $existing = IncomeSource::query()->where('active', true)->get()->first(fn ($s) => mb_strtolower($s->name) === mb_strtolower(trim($line['name'])));
        if ($existing) {
            return [$existing, false];
        }

        return [IncomeSource::create(['name' => mb_substr($line['name'], 0, 60), 'member_id' => $memberId, 'frequency' => $line['frequency'] ?? 'monthly', 'active' => true]), true];
    }

    /**
     * Savings are their own kind of line (a goal), never an expense.
     *
     * @return array{0: Goal, 1: bool}
     */
    private function goal(Workspace $workspace, User $by, array $line): array
    {
        $existing = Goal::query()->where('status', 'active')->get()->first(fn ($g) => mb_strtolower($g->name) === mb_strtolower(trim($line['name'])));
        if ($existing) {
            return [$existing, false];
        }

        $goal = app(GoalService::class)->create($workspace, $by, [
            'name' => mb_substr($line['name'], 0, 80),
            'target_amount' => '0.00',
        ]);
        if (($line['system_key'] ?? null) === 'emergency_fund') {
            $goal->forceFill(['type' => 'emergency', 'cover_months' => 3])->save();
        }

        return [$goal, true];
    }

    private function recurring(Workspace $workspace, User $by, string $kind, $target, ?int $memberId, string $amount, string $frequency, CarbonImmutable $month, ?string $label): void
    {
        if ($target instanceof Goal) {
            // A goal's monthly plan is its own recurring item (GoalService).
            $target->forceFill(['monthly_amount' => $amount])->save();
            app(GoalService::class)->syncMonthlyPlan($workspace, $target, $by);

            return;
        }

        $rule = new RecurringRule([
            'kind' => $kind,
            'category_id' => $kind === PlanEntry::EXPENSE ? $target->id : null,
            'income_source_id' => $kind === PlanEntry::INCOME ? $target->id : null,
            'member_id' => $memberId,
            'label' => $label,
            'amount' => $amount,
            'frequency' => $frequency === 'annual' ? 'annual' : 'monthly',
            'interval' => 1,
            'anchor_date' => $month->toDateString(),
            'created_by' => $by->id,
        ]);
        $rule->workspace_id = $workspace->id;
        // The new item replaces what was planned by hand on that line (no double counting).
        $conflicts = $label === null ? $this->generator->manualConflicts($rule) : collect();
        $rule->save();
        $this->generator->replaceManual($rule, $conflicts, $by);
        $this->generator->generate($rule);
    }

    private function total(Workspace $workspace, string $kind, $target, CarbonImmutable $month): string
    {
        return Dec::sum(PlanEntry::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)
            ->where('kind', $kind)->whereDate('month', $month->toDateString())
            ->where($kind === PlanEntry::INCOME ? 'income_source_id' : 'category_id', $target->id));
    }

    private function findByName($query, array $line): ?Category
    {
        $name = mb_strtolower(trim($line['name']));
        $key = $line['system_key'] ?? null;

        return $query->get()->first(fn ($c) => ($key && $c->system_key === $key) || mb_strtolower($c->name) === $name);
    }
}
