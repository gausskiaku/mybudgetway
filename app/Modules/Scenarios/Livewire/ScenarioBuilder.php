<?php

namespace App\Modules\Scenarios\Livewire;

use App\Modules\Goals\Models\Goal;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Scenarios\Models\ScenarioChange;
use App\Modules\Scenarios\Services\ScenarioService;
use App\Modules\Scenarios\Services\ScenarioTemplates;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Builds a what-if scenario with immediate feedback: every change is saved
 * and the projection (same engine) is recomputed on each update.
 */
class ScenarioBuilder extends Component
{
    #[Locked]
    public string $workspaceId = '';

    #[Locked]
    public string $scenarioId = '';

    public string $name = '';

    public int $horizon = 12;

    public string $startMonth = '';

    // New change form
    public string $targetType = 'category';

    public string $target = '';

    public string $newLineName = '';

    public string $mode = 'set';

    public string $amount = '';

    public string $changeStart = '';

    public string $changeEnd = '';

    public bool $oneTime = false;

    public function mount(Workspace $workspace, Scenario $scenario, ?string $template = null): void
    {
        $this->workspaceId = $workspace->public_id;
        $this->scenarioId = $scenario->public_id;
        $this->name = $scenario->name;
        $this->horizon = $scenario->horizon_months;
        $this->startMonth = $scenario->start_month->format('Y-m');
        $this->changeStart = $this->startMonth;

        if ($template && isset(ScenarioTemplates::all()[$template])) {
            $t = ScenarioTemplates::all()[$template];
            $this->targetType = $t['target_type'];
            $this->mode = $t['mode'];
            $this->amount = $t['amount'] === '0' ? '' : $t['amount'];
            $this->oneTime = $t['one_time'] ?? false;
            if (in_array($this->targetType, ['new_expense', 'new_income'], true)) {
                $this->newLineName = __('scenarios.templates.'.$template);
            }
        }
    }

    /**
     * @return array{0: Workspace, 1: Scenario}
     */
    private function context(): array
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->hasVerifiedEmail() && ! $user->isSuspended(), 403);
        $workspace = Workspace::query()->where('public_id', $this->workspaceId)->first();
        abort_unless($workspace && $user->isMemberOf($workspace), 404);
        app(CurrentWorkspace::class)->set($workspace);
        $scenario = Scenario::query()->where('public_id', $this->scenarioId)->firstOrFail();

        return [$workspace, $scenario];
    }

    private function ensureCanEdit(Workspace $workspace): void
    {
        abort_unless(Gate::allows('editPlan', $workspace), 403);
    }

    public function updatedName(): void
    {
        [$workspace, $scenario] = $this->context();
        $this->ensureCanEdit($workspace);
        $this->validate(['name' => ['required', 'string', 'max:80']]);
        $scenario->update(['name' => $this->name]);
    }

    public function updatedHorizon(): void
    {
        [$workspace, $scenario] = $this->context();
        $this->ensureCanEdit($workspace);
        $this->validate(['horizon' => ['required', Rule::in(Scenario::HORIZONS)]]);
        $scenario->update(['horizon_months' => $this->horizon]);
    }

    public function updatedStartMonth(): void
    {
        [$workspace, $scenario] = $this->context();
        $this->ensureCanEdit($workspace);
        $this->validate(['startMonth' => ['required', 'date_format:Y-m']]);
        $start = CarbonImmutable::parse($this->startMonth.'-01')->max($workspace->startMonth());
        $scenario->update(['start_month' => $start->toDateString()]);
        $this->startMonth = $start->format('Y-m');
    }

    public function addChange(): void
    {
        [$workspace, $scenario] = $this->context();
        $this->ensureCanEdit($workspace);

        $this->validate([
            'targetType' => ['required', Rule::in(ScenarioChange::TARGETS)],
            'target' => [in_array($this->targetType, ['new_expense', 'new_income'], true) ? 'nullable' : 'required', 'string', 'max:26'],
            'newLineName' => [in_array($this->targetType, ['new_expense', 'new_income'], true) ? 'required' : 'nullable', 'string', 'max:60'],
            'mode' => ['required', Rule::in(ScenarioChange::MODES)],
            'amount' => ['required', 'string', 'max:30'],
            'changeStart' => ['required', 'date_format:Y-m'],
            'changeEnd' => ['nullable', 'date_format:Y-m'],
        ]);

        $amount = $this->mode === 'percent'
            ? Dec::parseUserAmount($this->amount, 'amount', allowNegative: true)
            : Dec::parseUserAmount($this->amount, 'amount', allowNegative: $this->mode === 'add', allowZero: $this->mode === 'set');

        $targetId = match ($this->targetType) {
            'category' => Category::query()->where('public_id', $this->target)->firstOrFail()->id,
            'income_source' => IncomeSource::query()->where('public_id', $this->target)->firstOrFail()->id,
            'goal' => Goal::query()->where('public_id', $this->target)->firstOrFail()->id,
            default => null,
        };

        $change = new ScenarioChange([
            'scenario_id' => $scenario->id,
            'target_type' => $this->targetType,
            'target_id' => $targetId,
            'new_line_name' => $this->newLineName ?: null,
            'mode' => in_array($this->targetType, ['new_expense', 'new_income'], true) ? 'set' : $this->mode,
            'amount' => $amount,
            'start_month' => $this->changeStart.'-01',
            'end_month' => $this->oneTime || $this->changeEnd === '' ? null : $this->changeEnd.'-01',
            'one_time' => $this->oneTime,
        ]);
        $change->workspace_id = $workspace->id;
        $change->save();

        $this->reset(['target', 'amount', 'newLineName', 'changeEnd', 'oneTime']);
    }

    public function updateAmount(string $changeId, string $value): void
    {
        [$workspace, $scenario] = $this->context();
        $this->ensureCanEdit($workspace);
        $change = ScenarioChange::query()->where('scenario_id', $scenario->id)->where('public_id', $changeId)->firstOrFail();

        try {
            $amount = $change->mode === 'percent'
                ? Dec::parseUserAmount($value, 'amount', allowNegative: true)
                : Dec::parseUserAmount($value, 'amount', allowNegative: $change->mode === 'add', allowZero: true);
        } catch (ValidationException) {
            return; // keep the last valid value while the user types
        }
        $change->update(['amount' => $amount]);
    }

    public function removeChange(string $changeId): void
    {
        [$workspace, $scenario] = $this->context();
        $this->ensureCanEdit($workspace);
        ScenarioChange::query()->where('scenario_id', $scenario->id)->where('public_id', $changeId)->delete();
    }

    public function render(): View
    {
        [$workspace, $scenario] = $this->context();
        $scenario->load('changes');
        $cmp = app(ScenarioService::class)->compare($workspace, $scenario);

        $chart = [
            'type' => 'line',
            'currency' => $workspace->currency,
            'labels' => array_map(fn ($r) => Format::month($r['month'].'-01', true), $cmp['rows']),
            'datasets' => [
                ['label' => __('scenarios.current_plan'), 'data' => array_column($cmp['rows'], 'base_closing'), 'color' => 'planned', 'dash' => 'dashed'],
                ['label' => __('scenarios.with_scenario'), 'data' => array_column($cmp['rows'], 'scenario_closing'), 'color' => 'projected', 'fillBelowZero' => true],
            ],
        ];

        $names = [
            'category' => Category::query()->get()->pluck('name', 'id'),
            'income_source' => IncomeSource::query()->pluck('name', 'id'),
            'goal' => Goal::query()->pluck('name', 'id'),
        ];

        return view('livewire.scenario-builder', [
            'workspace' => $workspace,
            'scenario' => $scenario,
            'cmp' => $cmp,
            'chart' => $chart,
            'names' => $names,
            'canEdit' => Gate::allows('editPlan', $workspace),
            'categories' => Category::query()->active()->topLevel()->expense()->orderBy('name')->get(['id', 'public_id', 'name']),
            'sources' => IncomeSource::query()->where('active', true)->orderBy('name')->get(['id', 'public_id', 'name']),
            'goals' => Goal::query()->where('status', 'active')->orderBy('name')->get(['id', 'public_id', 'name']),
        ]);
    }
}
