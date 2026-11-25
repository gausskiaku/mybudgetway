<?php

namespace App\Modules\Scenarios\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Scenarios\Exceptions\ScenarioAlreadyApplied;
use App\Modules\Scenarios\Models\Scenario;
use App\Modules\Scenarios\Models\ScenarioChange;
use App\Modules\Scenarios\Services\ScenarioService;
use App\Modules\Scenarios\Services\ScenarioTemplates;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScenarioController extends Controller
{
    public function __construct(private ScenarioService $service) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        return view('scenarios.index', [
            'workspace' => $workspace,
            'scenarios' => Scenario::query()->withCount('changes')->latest('id')->get(),
            'templates' => array_keys(ScenarioTemplates::all()),
            'canEdit' => $request->user()->can('editPlan', $workspace),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'name' => ['nullable', 'required_without:template', 'string', 'max:80'],
            'start_month' => ['required', 'date_format:Y-m'],
            'horizon_months' => ['required', Rule::in(Scenario::HORIZONS)],
            'template' => ['nullable', Rule::in(array_keys(ScenarioTemplates::all()))],
            'description' => ['nullable', 'string', 'max:500'],
        ]);

        $start = CarbonImmutable::parse($data['start_month'].'-01')->max($workspace->startMonth());

        $scenario = Scenario::create([
            // Picking a template names the scenario after it unless a name was typed.
            'name' => trim((string) ($data['name'] ?? '')) !== '' ? $data['name'] : __('scenarios.templates.'.$data['template']),
            'description' => $data['description'] ?? null,
            'start_month' => $start->toDateString(),
            'horizon_months' => (int) $data['horizon_months'],
            'status' => 'draft',
            'created_by' => $request->user()->id,
        ]);

        $preset = ScenarioTemplates::all()[$data['template'] ?? ''] ?? null;
        if ($preset && ! empty($preset['changes'])) {
            foreach ($preset['changes'] as $c) {
                $change = new ScenarioChange([
                    'scenario_id' => $scenario->id,
                    'target_type' => $c['target_type'],
                    'new_line_name' => __('scenarios.template_lines.'.$c['name']),
                    'mode' => $c['mode'],
                    'amount' => $c['amount'],
                    'start_month' => $start->toDateString(),
                    'one_time' => $c['one_time'] ?? false,
                ]);
                $change->workspace_id = $workspace->id;
                $change->save();
            }

            return redirect()->route('workspace.whatif.show', [$workspace, $scenario]);
        }

        return redirect()->route('workspace.whatif.show', [$workspace, $scenario, 'template' => $data['template'] ?? null]);
    }

    public function show(Request $request, Workspace $workspace, Scenario $scenario): View
    {
        $this->authorize('view', $workspace);

        return view('scenarios.show', [
            'workspace' => $workspace,
            'scenario' => $scenario,
            'template' => $request->query('template'),
        ]);
    }

    public function destroy(Workspace $workspace, Scenario $scenario): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $scenario->delete();

        return redirect()->route('workspace.whatif', $workspace)->with('toast', __('scenarios.deleted'));
    }

    public function duplicate(Request $request, Workspace $workspace, Scenario $scenario): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $copy = $this->service->duplicate($scenario, $request->user());

        return redirect()->route('workspace.whatif.show', [$workspace, $copy])->with('toast', __('scenarios.duplicated'));
    }

    /**
     * Side by side comparison of up to 3 scenarios.
     */
    public function compare(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $ids = collect((array) $request->query('ids', []))->filter(fn ($id) => is_string($id) && strlen($id) === 26)->unique()->take(3);
        $scenarios = Scenario::query()->with('changes')->whereIn('public_id', $ids)->get();

        $results = $scenarios->map(fn (Scenario $s) => ['scenario' => $s, 'cmp' => $this->service->compare($workspace, $s)]);

        $chart = null;
        if ($results->isNotEmpty()) {
            $first = $results->first()['cmp'];
            $palette = ['projected', '#C678DD', '#E8B04A'];
            $chart = [
                'type' => 'line',
                'currency' => $workspace->currency,
                'labels' => array_map(fn ($r) => Format::month($r['month'].'-01', true), $first['rows']),
                'datasets' => array_merge(
                    [['label' => __('scenarios.current_plan'), 'data' => array_column($first['rows'], 'base_closing'), 'color' => 'planned', 'dash' => 'dashed']],
                    $results->values()->map(fn ($r, $i) => ['label' => $r['scenario']->name, 'data' => array_column($r['cmp']['rows'], 'scenario_closing'), 'color' => $palette[$i] ?? 'actual'])->all(),
                ),
            ];
        }

        return view('scenarios.compare', [
            'workspace' => $workspace,
            'all' => Scenario::query()->latest('id')->get(['id', 'public_id', 'name']),
            'selected' => $ids->all(),
            'results' => $results,
            'chart' => $chart,
        ]);
    }

    /**
     * Shows the exact list of plan entries that will change.
     */
    public function preview(Workspace $workspace, Scenario $scenario): View|RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        if ($scenario->isApplied()) {
            return redirect()->route('workspace.whatif.show', [$workspace, $scenario])->with('toast', __('scenarios.already_applied'));
        }
        $scenario->load('changes');

        return view('scenarios.apply', [
            'workspace' => $workspace,
            'scenario' => $scenario,
            'diff' => $this->service->diff($workspace, $scenario),
            'ruleChanges' => $this->service->ruleChanges($workspace, $scenario),
        ]);
    }

    public function apply(Request $request, Workspace $workspace, Scenario $scenario): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $request->validate(['confirm' => ['accepted']]);
        $scenario->load('changes');

        if ($scenario->isApplied()) {
            return redirect()->route('workspace.whatif.show', [$workspace, $scenario])
                ->withErrors(['scenario' => __('scenarios.already_applied')])->setStatusCode(303);
        }
        $rules = count($this->service->ruleChanges($workspace, $scenario));
        try {
            $count = $this->service->apply($workspace, $scenario, $request->user());
        } catch (ScenarioAlreadyApplied) {
            return redirect()->route('workspace.whatif.show', [$workspace, $scenario])->withErrors(['scenario' => __('scenarios.already_applied')]);
        }

        return redirect()->route('workspace.planning', [$workspace, 'month' => $scenario->start_month->format('Y-m')])
            ->with('toast', trans_choice('scenarios.applied', $count - $rules, ['count' => $count - $rules]).($rules ? ' '.trans_choice('scenarios.applied_rules', $rules, ['count' => $rules]) : ''));
    }
}
