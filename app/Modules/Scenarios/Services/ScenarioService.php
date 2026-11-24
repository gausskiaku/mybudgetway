<?php

namespace App\Modules\Scenarios\Services;

use App\Modules\Engine\FinancialEngine;
use App\Modules\Engine\GoalMath;
use App\Modules\Engine\Input\EngineInput;
use App\Modules\Engine\Input\ExpenseLine;
use App\Modules\Engine\Input\IncomeLine;
use App\Modules\Engine\Input\MonthInput;
use App\Modules\Engine\Input\SavingsLine;
use App\Modules\Engine\Result\EngineResult;
use App\Modules\Engine\Support\M;
use App\Modules\Engine\Support\Months;
use App\Modules\Goals\Models\Goal;
use App\Modules\Goals\Services\GoalService;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Scenarios\Models\ScenarioChange;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What-if: a scenario is a list of changes layered over the real plan.
 * Projections run through the SAME FinancialEngine as the budget, starting
 * from the projected balance just before the scenario's first month.
 * Applying writes plan entries through PlanningService (revisions tagged
 * with the scenario). Transactions are never touched.
 */
class ScenarioService
{
    public function __construct(
        private LedgerReader $reader,
        private FinancialEngine $engine,
        private PlanningService $planning,
    ) {}

    public function window(Scenario $scenario): array
    {
        $start = $scenario->start_month->format('Y-m');

        return [$start, Months::add($start, $scenario->horizon_months - 1)];
    }

    /**
     * Baseline (unchanged plan) and scenario results over the horizon.
     *
     * @return array{baseline: EngineResult, scenario: EngineResult, input: EngineInput}
     */
    public function project(Workspace $workspace, Scenario $scenario): array
    {
        [$start, $end] = $this->window($scenario);
        $wsStart = $workspace->startMonth()->format('Y-m');
        $start = max($start, $wsStart);

        $full = $this->reader->input($workspace, max($end, Months::add(now()->format('Y-m'), 12)));
        $fullResult = $this->engine->run($full);

        // Opening of the horizon = projected balance at the end of the previous month.
        $opening = $start === $wsStart
            ? $full->openingBalance
            : $fullResult->month(Months::add($start, -1))->projectedClosing;

        $months = [];
        foreach (Months::between($start, $end) as $ym) {
            $months[$ym] = $full->month($ym);
        }
        $base = $full->withMonths($months, $opening, $start, $end);

        $changes = $scenario->relationLoaded('changes') ? $scenario->changes : $scenario->changes()->get();
        $modified = $this->applyChanges($workspace, $base, $changes);

        return [
            'baseline' => $this->engine->run($base),
            'scenario' => $this->engine->run($modified),
            'input' => $modified,
        ];
    }

    /**
     * Comparison figures for the UI (scenario vs unchanged projection).
     *
     * @return array<string, mixed>
     */
    public function compare(Workspace $workspace, Scenario $scenario): array
    {
        $p = $this->project($workspace, $scenario);
        /** @var EngineResult $b */
        $b = $p['baseline'];
        /** @var EngineResult $s */
        $s = $p['scenario'];
        $cur = $workspace->currency;

        $rows = [];
        foreach ($s->months as $ym => $row) {
            $base = $b->month($ym);
            $rows[] = [
                'month' => $ym,
                'base_result' => $base->projectedResult,
                'scenario_result' => $row->projectedResult,
                'base_closing' => $base->projectedClosing,
                'scenario_closing' => $row->projectedClosing,
                'delta' => M::str(M::of($row->projectedClosing, $cur)->minus(M::of($base->projectedClosing, $cur))),
            ];
        }

        $first = $s->first()->month;

        return [
            'rows' => $rows,
            'base_end' => $b->last()->projectedClosing,
            'scenario_end' => $s->last()->projectedClosing,
            'delta_end' => M::str(M::of($s->last()->projectedClosing, $cur)->minus(M::of($b->last()->projectedClosing, $cur))),
            'base_lowest' => $b->lowestProjected(),
            'scenario_lowest' => $s->lowestProjected(),
            'base_first_deficit' => $b->firstProjectedDeficit($first, count($rows)),
            'scenario_first_deficit' => $s->firstProjectedDeficit($first, count($rows)),
            'goals' => $this->goalDates($workspace, $scenario, $p['input']),
            'baseline' => $b,
            'scenario' => $s,
        ];
    }

    /**
     * @param  Collection<int, ScenarioChange>  $changes
     */
    public function applyChanges(Workspace $workspace, EngineInput $input, Collection $changes): EngineInput
    {
        $cur = $workspace->currency;
        $months = $input->months;
        $sourcePlans = $this->incomeSourcePlans($workspace, $input->startMonth, $input->endMonth);

        foreach ($changes as $change) {
            foreach ($this->monthsOf($change, $input->startMonth, $input->endMonth) as $ym) {
                $m = $months[$ym] ?? MonthInput::empty();
                $income = $m->incomeLines;
                $expense = $m->expenseLines;
                $savings = $m->savingsLines;
                $amount = M::of((string) $change->amount, $cur);

                switch ($change->target_type) {
                    case 'category':
                        $key = (string) $change->target_id;
                        $line = $expense[$key] ?? new ExpenseLine($key, '0', '0', $this->categoryName($change->target_id));
                        $new = $this->transform(M::of($line->planned, $cur), $change->mode, $amount, (string) $change->amount);
                        $expense[$key] = new ExpenseLine($key, M::str($new), $line->actual, $line->label, $line->warnPct, $line->exceedPct);
                        break;

                    case 'goal':
                        $key = (string) $change->target_id;
                        $line = $savings[$key] ?? new SavingsLine($key, '0', '0', '');
                        $new = $this->transform(M::of($line->planned, $cur), $change->mode, $amount, (string) $change->amount);
                        $savings[$key] = new SavingsLine($key, M::str($new), $line->actual, $line->label);
                        break;

                    case 'income_source':
                        $current = M::of($sourcePlans[$change->target_id][$ym] ?? '0', $cur);
                        $new = $this->transform($current, $change->mode, $amount, (string) $change->amount);
                        $delta = $new->minus($current);
                        if (! $delta->isZero()) {
                            $income[] = new IncomeLine('scenario-'.$change->id, M::str($delta), IncomeLine::EXPECTED, '0', null, '');
                        }
                        break;

                    case 'new_expense':
                        $key = 'new-'.$change->id;
                        $line = $expense[$key] ?? new ExpenseLine($key, '0', '0', (string) $change->new_line_name);
                        $new = $this->transform(M::of($line->planned, $cur), $change->mode === 'percent' ? 'set' : $change->mode, $amount, (string) $change->amount);
                        $expense[$key] = new ExpenseLine($key, M::str($new), '0', (string) $change->new_line_name);
                        break;

                    case 'new_income':
                        $income[] = new IncomeLine('scenario-'.$change->id, M::str($amount), IncomeLine::EXPECTED, '0', null, (string) $change->new_line_name);
                        break;
                }

                $months[$ym] = new MonthInput($income, $expense, $savings, $m->otherIncome, $m->adjustments, $m->closed);
            }
        }

        return $input->withMonths($months);
    }

    /**
     * The exact plan entries that applying the scenario will write.
     *
     * @return list<array{change: ScenarioChange, month: string, line: string, type: string, old: string, new: string}>
     */
    public function diff(Workspace $workspace, Scenario $scenario): array
    {
        [$start, $end] = $this->window($scenario);
        $start = max($start, $workspace->startMonth()->format('Y-m'));
        $input = $this->reader->input($workspace, max($end, Months::add(now()->format('Y-m'), 12)));
        $sourcePlans = $this->incomeSourcePlans($workspace, $start, $end);
        $cur = $workspace->currency;
        $out = [];

        foreach ($scenario->changes as $change) {
            foreach ($this->monthsOf($change, $start, $end) as $ym) {
                $amount = M::of((string) $change->amount, $cur);
                [$old, $line, $type] = match ($change->target_type) {
                    'category' => [M::of($input->month($ym)->expenseLines[(string) $change->target_id]->planned ?? '0', $cur), $this->categoryName($change->target_id), 'category'],
                    'goal' => [M::of($input->month($ym)->savingsLines[(string) $change->target_id]->planned ?? '0', $cur), (string) Goal::query()->whereKey($change->target_id)->value('name'), 'goal'],
                    'income_source' => [M::of($sourcePlans[$change->target_id][$ym] ?? '0', $cur), (string) IncomeSource::query()->whereKey($change->target_id)->value('name'), 'income_source'],
                    'new_expense' => [M::zero($cur), (string) $change->new_line_name, 'new_expense'],
                    'new_income' => [M::zero($cur), (string) $change->new_line_name, 'new_income'],
                };
                $mode = in_array($change->target_type, ['new_expense', 'new_income'], true) && $change->mode === 'percent' ? 'set' : $change->mode;
                $new = $this->transform($old, $mode, $amount, (string) $change->amount);
                if ($new->isNegative()) {
                    $new = M::zero($cur);
                }
                if (! $new->isEqualTo($old)) {
                    $out[] = ['change' => $change, 'month' => $ym, 'line' => $line, 'type' => $type, 'old' => M::str($old), 'new' => M::str($new)];
                }
            }
        }

        return $out;
    }

    /**
     * Writes the diff through the normal planning service. Never touches
     * transactions. Revisions are tagged with the scenario.
     */
    public function apply(Workspace $workspace, Scenario $scenario, User $by): int
    {
        $diff = $this->diff($workspace, $scenario);

        DB::transaction(function () use ($workspace, $scenario, $by, $diff) {
            $created = [];
            foreach ($diff as $d) {
                $change = $d['change'];
                $target = match ($d['type']) {
                    'category' => Category::query()->findOrFail($change->target_id),
                    'goal' => Goal::query()->findOrFail($change->target_id),
                    'income_source' => IncomeSource::query()->findOrFail($change->target_id),
                    'new_expense' => $created[$change->id] ??= Category::create([
                        'kind' => 'expense', 'name' => $change->new_line_name, 'icon' => 'dots', 'color' => Category::COLORS[8],
                        'sort' => (int) Category::query()->max('sort') + 1,
                    ]),
                    'new_income' => $created[$change->id] ??= IncomeSource::create([
                        'name' => $change->new_line_name, 'frequency' => 'irregular', 'active' => true,
                    ]),
                };

                $this->planning->setLineTotal($workspace, $target, CarbonImmutable::parse($d['month'].'-01'), $d['new'], PlanningService::SCOPE_MONTH, $by, 'scenario', $scenario->id);
            }

            $scenario->update(['status' => 'applied', 'applied_at' => now()]);
        });

        return count($diff);
    }

    public function duplicate(Scenario $scenario, User $by): Scenario
    {
        return DB::transaction(function () use ($scenario, $by) {
            $copy = $scenario->replicate(['public_id', 'status', 'applied_at']);
            $copy->name = __('scenarios.copy_of', ['name' => $scenario->name]);
            $copy->status = 'draft';
            $copy->created_by = $by->id;
            $copy->save();
            foreach ($scenario->changes as $change) {
                $c = $change->replicate(['public_id']);
                $c->scenario_id = $copy->id;
                $c->save();
            }

            return $copy;
        });
    }

    /**
     * @return list<string>
     */
    private function monthsOf(ScenarioChange $change, string $start, string $end): array
    {
        $from = max($change->start_month->format('Y-m'), $start);
        if ($change->one_time) {
            $ym = $change->start_month->format('Y-m');

            return $ym >= $start && $ym <= $end ? [$ym] : [];
        }
        $to = $change->end_month ? min($change->end_month->format('Y-m'), $end) : $end;

        return $from <= $to ? Months::between($from, $to) : [];
    }

    private function transform(Money $current, string $mode, Money $amount, string $raw): Money
    {
        return match ($mode) {
            'set' => $amount,
            'add' => $current->plus($amount),
            'percent' => M::applyPercent($current, $raw),
            default => $current,
        };
    }

    /**
     * @return array<int, array<string, string>> source id => month => planned total
     */
    private function incomeSourcePlans(Workspace $workspace, string $start, string $end): array
    {
        $out = [];
        foreach (DB::table('plan_entries')->where('workspace_id', $workspace->id)->where('kind', 'income')
            ->whereBetween('month', [$start.'-01', Months::lastDay($end)])
            ->groupBy('income_source_id', 'month')
            ->selectRaw("income_source_id, DATE_FORMAT(month, '%Y-%m') as ym, SUM(amount) as total")->get() as $r) {
            $out[$r->income_source_id][$r->ym] = Dec::normalize($r->total);
        }

        return $out;
    }

    private function categoryName(?int $id): string
    {
        return $id ? (string) Category::query()->withoutGlobalScope('workspace')->whereKey($id)->value('name') : '';
    }

    /**
     * Goal completion dates with the scenario's savings plan vs today's.
     *
     * @return list<array{name: string, base: ?string, scenario: ?string}>
     */
    private function goalDates(Workspace $workspace, Scenario $scenario, EngineInput $input): array
    {
        $changed = $scenario->changes->where('target_type', 'goal')->pluck('target_id')->unique();
        if ($changed->isEmpty()) {
            return [];
        }

        $service = app(GoalService::class);
        $first = $input->startMonth;
        $out = [];
        foreach (Goal::query()->whereIn('id', $changed)->get() as $goal) {
            $saved = $service->saved($goal);
            $base = GoalMath::summary($workspace->currency, (string) $goal->target_amount, $saved, $goal->monthly_amount ? (string) $goal->monthly_amount : null, $first);
            $monthly = $input->month($first)->savingsLines[(string) $goal->id]->planned ?? null;
            $scen = GoalMath::summary($workspace->currency, (string) $goal->target_amount, $saved, $monthly, $first);
            $out[] = ['name' => $goal->name, 'base' => $base['eta_month'], 'scenario' => $scen['eta_month']];
        }

        return $out;
    }
}
