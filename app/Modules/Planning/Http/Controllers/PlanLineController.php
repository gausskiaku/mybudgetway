<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Goals\Models\Goal;
use App\Modules\Insights\Services\LedgerReader;
use App\Modules\Insights\Services\PlannerInsights;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\LineBuilder;
use App\Modules\Planning\Services\LineCatalogue;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "+ Add a line" (one line with its amount, in one step), the catalogue of
 * common lines, and "change the amount from a month".
 */
class PlanLineController extends Controller
{
    public function __construct(private LineBuilder $builder, private RecurringGenerator $generator) {}

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'type' => ['required', Rule::in(['expense', 'income', 'savings'])],
            'name' => ['required', 'string', 'max:60'],
            'parent' => ['nullable', 'string', 'size:26'],
            'icon' => ['nullable', Rule::in(Category::ICONS)],
            'color' => ['nullable', Rule::in(Category::COLORS)],
            'essential' => ['nullable', 'boolean'],
            'amount' => ['nullable', 'string', 'max:60'],
            'scope' => ['required', Rule::in([LineBuilder::SCOPE_MONTH, LineBuilder::SCOPE_RECURRING, LineBuilder::SCOPE_YEAR])],
            'month' => ['required', 'date_format:Y-m'],
        ]);

        $parentId = ! empty($data['parent']) && $data['type'] === 'expense'
            ? Category::query()->where('public_id', $data['parent'])->whereNull('parent_id')->firstOrFail()->id : null;

        $result = $this->builder->add($workspace, $request->user(), [
            'type' => $data['type'],
            'name' => $data['name'],
            'parent_id' => $parentId,
            'icon' => $data['icon'] ?? null,
            'color' => $data['color'] ?? null,
            'essential' => $request->boolean('essential'),
            'amount' => filled($data['amount'] ?? null) ? Dec::parseUserAmount($data['amount'], 'amount', allowZero: true) : null,
            'scope' => $data['scope'],
            'month' => CarbonImmutable::parse($data['month'].'-01'),
        ]);

        return redirect()->route('workspace.planning', [$workspace, 'month' => $data['month']])
            ->with('toast', $result['created'] ? __('planning.line_added', ['name' => $result['model']->name]) : __('planning.line_updated', ['name' => $result['model']->name]));
    }

    public function catalogue(Request $request, Workspace $workspace): View
    {
        $this->authorize('editPlan', $workspace);
        $keys = Category::query()->whereNotNull('system_key')->pluck('system_key')->all();

        return view('planning.catalogue', [
            'workspace' => $workspace,
            'existing' => array_flip($keys),
            'month' => $request->query('month', now()->format('Y-m')),
        ]);
    }

    public function storeCatalogue(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'items' => ['array'],
            'items.*.on' => ['nullable', 'boolean'],
            'items.*.name' => ['nullable', 'string', 'max:60'],
            'items.*.amount' => ['nullable', 'string', 'max:60'],
            'custom' => ['array', 'max:10'],
            'custom.*.name' => ['nullable', 'string', 'max:60'],
            'custom.*.amount' => ['nullable', 'string', 'max:60'],
            'month' => ['required', 'date_format:Y-m'],
        ]);
        $month = CarbonImmutable::parse($data['month'].'-01');
        $count = 0;

        DB::transaction(function () use ($data, $workspace, $request, $month, &$count) {
            foreach ($data['items'] ?? [] as $key => $item) {
                $def = LineCatalogue::item((string) $key);
                if (! $def || empty($item['on'])) {
                    continue;
                }
                [$icon, $essential, $frequency, $kind] = $def;
                $default = __('catalogue.items.'.$key);
                $name = trim((string) ($item['name'] ?? '')) ?: $default;
                $result = $this->builder->add($workspace, $request->user(), [
                    'type' => $kind,
                    'name' => $name,
                    // Renamed inline: keep the custom name in every language.
                    'system_key' => $name === $default ? (string) $key : null,
                    'icon' => $icon,
                    'essential' => $essential,
                    'amount' => filled($item['amount'] ?? null) ? Dec::parseUserAmount($item['amount'], "items.{$key}.amount", allowZero: true) : null,
                    'scope' => LineBuilder::SCOPE_RECURRING,
                    'frequency' => $frequency,
                    'month' => $month,
                ]);
                $count += $result['created'] ? 1 : 0;
            }
            foreach ($data['custom'] ?? [] as $i => $item) {
                if (trim((string) ($item['name'] ?? '')) === '') {
                    continue;
                }
                $result = $this->builder->add($workspace, $request->user(), [
                    'type' => 'expense',
                    'name' => $item['name'],
                    'amount' => filled($item['amount'] ?? null) ? Dec::parseUserAmount($item['amount'], "custom.{$i}.amount", allowZero: true) : null,
                    'scope' => LineBuilder::SCOPE_RECURRING,
                    'month' => $month,
                ]);
                $count += $result['created'] ? 1 : 0;
            }
        });

        return redirect()->route('workspace.planning', [$workspace, 'month' => $data['month']])
            ->with('toast', trans_choice('catalogue.created', $count, ['count' => $count]));
    }

    /**
     * Zero-based budget: send what is left to assign this month to a goal.
     */
    public function assign(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m'], 'goal' => ['required', 'string', 'size:26']]);
        $month = CarbonImmutable::parse($data['month'].'-01');
        $goal = Goal::query()->where('public_id', $data['goal'])->firstOrFail();
        $row = app(LedgerReader::class)->result($workspace, $data['month'])->month($data['month']);
        $left = PlannerInsights::leftToAssign($row->plannedIncome, $row->plannedExpenses, $row->plannedSavings, $workspace->currency);
        if (! BigDecimal::of($left)->isPositive()) {
            return back();
        }
        $current = $row->savingsLines[(string) $goal->id]['planned'] ?? '0.00';
        app(PlanningService::class)->setLineTotal($workspace, $goal, $month, (string) BigDecimal::of($current)->plus($left)->toScale(2), PlanningService::SCOPE_MONTH, $request->user());

        return back()->with('toast', __('planner.sent_to_goal', ['amount' => Format::money($left, $workspace->currency), 'month' => Format::month($month), 'goal' => $goal->name]));
    }

    /**
     * New amount from a month on (raise, rent increase): the recurring item is
     * split; a line planned by hand becomes a recurring item from that month.
     */
    public function changeFrom(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate([
            'target_type' => ['required', Rule::in(['category', 'income_source'])],
            'target' => ['required', 'string', 'size:26'],
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'string', 'max:60'],
        ]);
        $from = CarbonImmutable::parse($data['month'].'-01')->max($workspace->startMonth());
        $amount = Dec::parseUserAmount($data['amount'], 'amount', allowZero: true);
        $target = $data['target_type'] === 'category'
            ? Category::query()->where('public_id', $data['target'])->firstOrFail()
            : IncomeSource::query()->where('public_id', $data['target'])->firstOrFail();
        $column = $target instanceof Category ? 'category_id' : 'income_source_id';

        DB::transaction(function () use ($target, $column, $from, $amount, $workspace, $request) {
            $rules = RecurringRule::query()->where($column, $target->id)->whereNull('paused_at')
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $from->toDateString()))->get();

            if ($rules->count() === 1) {
                $this->generator->changeFrom($rules->first(), $from, $amount);

                return;
            }

            // No (or several) recurring items: from now on, one monthly item carries the line.
            foreach ($rules as $rule) {
                $rule->update(['end_date' => $from->subDay()->toDateString()]);
                $this->generator->deleteFuture($rule, $from);
            }
            $rule = new RecurringRule([
                'kind' => $target instanceof Category ? PlanEntry::EXPENSE : PlanEntry::INCOME,
                'category_id' => $target instanceof Category ? $target->id : null,
                'income_source_id' => $target instanceof IncomeSource ? $target->id : null,
                'member_id' => $target instanceof IncomeSource ? $target->member_id : ($workspace->type === 'personal' ? $workspace->owner_id : null),
                'amount' => $amount,
                'frequency' => 'monthly',
                'interval' => 1,
                'anchor_date' => $from->toDateString(),
                'created_by' => $request->user()->id,
            ]);
            $rule->workspace_id = $workspace->id;
            $conflicts = $this->generator->manualConflicts($rule);
            $rule->save();
            $this->generator->replaceManual($rule, $conflicts, $request->user());
            $this->generator->generate($rule);
        });

        return back()->with('toast', __('planning.amount_changed_from', ['month' => Format::month($from)]));
    }
}
