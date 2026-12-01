<?php

namespace App\Modules\Planning\Services;

use App\Modules\Engine\Support\Months;
use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Insights\Services\PlannerInsights;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a plan line in one step: the category / income source / savings
 * goal AND its planned amount — this month only, every month of the year,
 * or repeating every month (an open-ended recurring item). An existing line
 * with the same name is reused, never duplicated.
 *
 * A yearly line (frequency "annual") is paid in its due month: it repeats
 * every year on that month and, by default, is provisioned every month
 * (annual_target + due_month on its category, see the engine).
 */
class LineBuilder
{
    public const SCOPE_MONTH = 'month';

    public const SCOPE_YEAR = 'year';

    public const SCOPE_RECURRING = 'recurring';

    public function __construct(private PlanningService $planning, private RecurringGenerator $generator) {}

    /**
     * @param  array{type: string, name: string, system_key?: ?string, parent_id?: ?int, icon?: ?string, color?: ?string, essential?: bool, amount?: ?string, scope?: string, frequency?: string, month?: ?CarbonImmutable, due_month?: ?int, provision?: bool}  $line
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
                'savings' => $this->goal($workspace, $by, $line, $hasAmount ? $amount : null, $month),
                default => $this->category($line),
            };

            if ($hasAmount) {
                // A sub-line has its own plan, which rolls up to its main line. A yearly
                // bill is provisioned on the main line.
                $target = $model instanceof Category && $model->parent_id && ($line['frequency'] ?? 'monthly') === 'annual'
                    ? Category::query()->find($model->parent_id) : $model;
                $kind = match (true) {
                    $target instanceof IncomeSource => PlanEntry::INCOME,
                    $target instanceof Goal => PlanEntry::SAVINGS,
                    default => PlanEntry::EXPENSE,
                };

                $frequency = $line['frequency'] ?? 'monthly';
                if ($frequency === 'annual' && $kind === PlanEntry::EXPENSE) {
                    // A yearly bill: paid in its due month (default: 12 months from now), every year.
                    $due = (int) ($line['due_month'] ?? 0) ?: (int) $month->addMonths(11)->month;
                    $anchor = $month->setMonth($due);
                    if ($anchor->lt($month)) {
                        $anchor = $anchor->addYear();
                    }
                    $this->recurring($workspace, $by, $kind, $target, $memberId, $amount, 'annual', $anchor, $model !== $target ? $model->name : null);
                    if ($line['provision'] ?? true) {
                        $this->provision($target, $amount, $due, $month);
                    }
                } elseif ($scope === self::SCOPE_RECURRING) {
                    $this->recurring($workspace, $by, $kind, $target, $memberId, $amount, $frequency, $month, $model !== $target ? $model->name : null);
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
     * Spread a yearly bill with a monthly provision: the category keeps the
     * yearly amount and its due month (the engine sets a share aside every
     * month and pays the bill from that reserve).
     */
    public function provision(Category $category, string $amount, int $dueMonth, ?CarbonImmutable $from = null): void
    {
        // Provisioned from the month it is set up, never retroactively.
        if ($category->provision_from && $category->annual_target !== null) {
            $category->forceFill(['provision_history' => $category->provisionHistoryWith($amount, $dueMonth), 'annual_target' => $amount, 'due_month' => $dueMonth])->save();

            return;
        }
        $category->forceFill(['annual_target' => $amount, 'due_month' => $dueMonth, 'provision_from' => ($from ?? CarbonImmutable::now())->startOfMonth()->toDateString()])->save();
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
    private function goal(Workspace $workspace, User $by, array $line, ?string $monthly, CarbonImmutable $month): array
    {
        $emergency = ($line['system_key'] ?? null) === 'emergency_fund';
        $existing = Goal::query()->where('status', 'active')->get()->first(fn ($g) => mb_strtolower($g->name) === mb_strtolower(trim($line['name'])) || ($emergency && $g->type === 'emergency'));
        if ($existing) {
            return [$existing, false];
        }

        // A goal always has a positive target (a target of 0 would look "reached 100 %").
        $target = BigDecimal::zero();
        if ($emergency) {
            // 3 months of essential spending (or of all planned spending).
            $ym = $month->format('Y-m');
            $result = app(LedgerReader::class)->result($workspace, Months::add(max($ym, now()->format('Y-m')), 12));
            $essential = app(PlannerInsights::class)->essentialMonthly($result, $ym);
            $base = BigDecimal::of($essential)->isPositive() ? $essential : ($result->has($ym) ? $result->month($ym)->plannedExpenses : '0');
            $target = BigDecimal::of(PlannerInsights::emergencyTarget($base, 3));
        }
        if (! $target->isPositive() && $monthly !== null) {
            $target = BigDecimal::of($monthly)->multipliedBy(12); // one year of savings, editable
        }
        if (! $target->isPositive()) {
            throw ValidationException::withMessages(['amount' => __('planning.savings_needs_amount')]);
        }

        $goal = app(GoalService::class)->create($workspace, $by, [
            'name' => mb_substr($line['name'], 0, 80),
            'target_amount' => (string) $target->toScale(2),
        ]);
        if ($emergency) {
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
