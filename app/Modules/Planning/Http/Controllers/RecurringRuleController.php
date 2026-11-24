<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Recurring income and expenses (salary, mortgage, subscriptions...).
 * They are planned entries until the payment is recorded separately.
 */
class RecurringRuleController extends Controller
{
    public function __construct(private RecurringGenerator $generator) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        return view('planning.recurring', [
            'workspace' => $workspace,
            'rules' => RecurringRule::query()->with(['category:id,name,icon,color', 'incomeSource:id,name', 'goal:id,name', 'member:id,name'])
                ->orderByRaw('paused_at IS NOT NULL')->orderBy('kind')->orderBy('anchor_date')->get(),
            'categories' => Category::query()->active()->topLevel()->expense()->orderBy('name')->get(),
            'sources' => IncomeSource::query()->where('active', true)->orderBy('name')->get(),
            'members' => User::query()->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))->orderBy('name')->pluck('name', 'public_id')->all(),
            'canEdit' => $request->user()->can('editPlan', $workspace),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'kind' => ['required', Rule::in([PlanEntry::EXPENSE, PlanEntry::INCOME])],
            'target' => ['required', 'string', 'size:26'],
            'label' => ['nullable', 'string', 'max:80'],
            'amount' => ['required', 'string', 'max:60'],
            'frequency' => ['required', Rule::in(RecurringRule::FREQUENCIES)],
            'anchor_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:anchor_date'],
            'member' => ['nullable', 'string', 'max:26'],
        ]);

        $target = $data['kind'] === PlanEntry::INCOME
            ? IncomeSource::query()->where('public_id', $data['target'])->firstOrFail()
            : Category::query()->where('public_id', $data['target'])->firstOrFail();

        $memberId = null;
        if (! empty($data['member']) && $data['member'] !== 'shared') {
            $memberId = WorkspaceMember::query()->where('workspace_id', $workspace->id)
                ->whereHas('user', fn ($q) => $q->where('public_id', $data['member']))->value('user_id');
        }

        DB::transaction(function () use ($data, $target, $memberId, $workspace, $request) {
            $rule = RecurringRule::create([
                'kind' => $data['kind'],
                'category_id' => $target instanceof Category ? $target->id : null,
                'income_source_id' => $target instanceof IncomeSource ? $target->id : null,
                'member_id' => $memberId ?? ($target instanceof IncomeSource ? $target->member_id : null),
                'label' => $data['label'] ?? null,
                'amount' => Dec::parseUserAmount($data['amount']),
                'frequency' => $data['frequency'],
                'interval' => 1,
                'anchor_date' => CarbonImmutable::parse($data['anchor_date'])->max($workspace->startMonth())->toDateString(),
                'end_date' => $data['end_date'] ?? null,
                'created_by' => $request->user()->id,
            ]);
            $this->generator->generate($rule);
        });

        return back()->with('toast', __('recurring.created'));
    }

    /**
     * Changes apply from the current month on; past months stay as they were.
     */
    public function update(Request $request, Workspace $workspace, RecurringRule $recurringRule): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'label' => ['nullable', 'string', 'max:80'],
            'amount' => ['required', 'string', 'max:60'],
            'frequency' => ['required', Rule::in(RecurringRule::FREQUENCIES)],
            'end_date' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($recurringRule, $data) {
            $recurringRule->update([
                'label' => $data['label'] ?? null,
                'amount' => Dec::parseUserAmount($data['amount']),
                'frequency' => $data['frequency'],
                'end_date' => $data['end_date'] ?? null,
            ]);
            $this->generator->regenerateFuture($recurringRule, CarbonImmutable::now()->startOfMonth());
        });

        return back()->with('toast', __('recurring.updated'));
    }

    public function pause(Workspace $workspace, RecurringRule $recurringRule): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        if ($recurringRule->isPaused()) {
            $recurringRule->update(['paused_at' => null]);
            $this->generator->generate($recurringRule->fresh());

            return back()->with('toast', __('recurring.resumed'));
        }

        $recurringRule->update(['paused_at' => now()]);
        $this->generator->deleteFuture($recurringRule, CarbonImmutable::now()->startOfMonth()->addMonth());

        return back()->with('toast', __('recurring.paused'));
    }

    /**
     * Cancel: future planned entries disappear, past months are kept.
     */
    public function destroy(Workspace $workspace, RecurringRule $recurringRule): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        DB::transaction(function () use ($recurringRule) {
            $this->generator->deleteFuture($recurringRule, CarbonImmutable::now()->startOfMonth()->addMonth());
            $recurringRule->delete();
        });

        return back()->with('toast', __('recurring.deleted'));
    }
}
