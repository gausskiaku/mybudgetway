<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\FixedExpenses;
use App\Modules\Planning\Services\LineBuilder;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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

        $rules = RecurringRule::query()->with(['category:id,name,icon,color,system_key', 'incomeSource:id,name', 'goal:id,name', 'member:id,name'])
            ->orderByRaw('paused_at IS NOT NULL')->orderBy('kind')->orderBy('anchor_date')->get();
        $today = CarbonImmutable::today();
        // Next date of each rule (within two years), for the cards.
        $next = [];
        foreach ($rules as $rule) {
            $next[$rule->id] = $this->generator->occurrences($rule, $today, $today->addYears(2))[0] ?? null;
        }
        [$ended, $active] = $rules->partition(fn ($r) => $r->end_date !== null && $r->end_date->lt($today));

        return view('planning.recurring', [
            'workspace' => $workspace,
            'rules' => $active->values(),
            'ended' => $ended->values(),
            'next' => $next,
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
            'paid_by' => ['nullable', 'string', 'max:26'],
            'existing' => ['nullable', Rule::in([RecurringGenerator::REPLACE, RecurringGenerator::ADD])],
        ]);

        $target = $data['kind'] === PlanEntry::INCOME
            ? IncomeSource::query()->where('public_id', $data['target'])->firstOrFail()
            : Category::query()->where('public_id', $data['target'])->firstOrFail();

        $memberId = null;
        if ($workspace->type === 'personal') {
            // No "shared" in a personal space: everything belongs to its owner.
            $memberId = $workspace->owner_id;
        } elseif (! empty($data['member']) && $data['member'] !== 'shared') {
            $memberId = WorkspaceMember::query()->where('workspace_id', $workspace->id)
                ->whereHas('user', fn ($q) => $q->where('public_id', $data['member']))->value('user_id');
        }

        $attributes = [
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
        ] + $this->payer($request, $workspace, $data['kind']) + FixedExpenses::columns($this->mode($request, $data['kind']));

        // Same line already planned by hand in those months? Ask: replace or add on top.
        $draft = new RecurringRule($attributes);
        $draft->workspace_id = $workspace->id;
        $conflicts = $this->generator->manualConflicts($draft);
        if ($conflicts->isNotEmpty() && empty($data['existing'])) {
            return back()->withInput()->with('recurring_conflict', $this->conflictSummary('new', $conflicts, $workspace));
        }

        DB::transaction(function () use ($attributes, $conflicts, $data, $request) {
            $rule = RecurringRule::create($attributes);
            if (($data['existing'] ?? RecurringGenerator::REPLACE) === RecurringGenerator::REPLACE) {
                $this->generator->replaceManual($rule, $conflicts, $request->user());
            }
            $this->generator->generate($rule);
            // "Every year": spread the bill with a monthly provision (default on).
            if ($rule->kind === PlanEntry::EXPENSE && $rule->frequency === 'annual' && $request->boolean('spread', true) && $rule->category) {
                app(LineBuilder::class)->provision($rule->category, (string) $rule->amount, (int) $rule->anchor_date->month);
            }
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
            'paid_by' => ['nullable', 'string', 'max:26'],
            'existing' => ['nullable', Rule::in([RecurringGenerator::REPLACE, RecurringGenerator::ADD])],
        ]);

        $changes = [
            'label' => $data['label'] ?? null,
            'amount' => Dec::parseUserAmount($data['amount']),
            'frequency' => $data['frequency'],
            'end_date' => $data['end_date'] ?? null,
        ] + $this->payer($request, $workspace, $recurringRule->kind) + FixedExpenses::columns($this->mode($request, $recurringRule->kind));
        $draft = (clone $recurringRule)->fill($changes);
        $conflicts = $this->generator->manualConflicts($draft, CarbonImmutable::now()->startOfMonth());
        if ($conflicts->isNotEmpty() && empty($data['existing'])) {
            return back()->withInput()->with('recurring_conflict', $this->conflictSummary($recurringRule->public_id, $conflicts, $workspace));
        }

        DB::transaction(function () use ($recurringRule, $changes, $conflicts, $data, $request) {
            $recurringRule->update($changes);
            if (($data['existing'] ?? RecurringGenerator::REPLACE) === RecurringGenerator::REPLACE) {
                $this->generator->replaceManual($recurringRule, $conflicts, $request->user());
            }
            $this->generator->regenerateFuture($recurringRule, CarbonImmutable::now()->startOfMonth());
        });

        return back()->with('toast', __('recurring.updated'));
    }

    /**
     * The usual payer of a shared recurring expense (empty: whoever records it).
     *
     * @return array<string, ?int>
     */
    private function payer(Request $request, Workspace $workspace, string $kind): array
    {
        if ($workspace->type === 'personal' || $kind !== PlanEntry::EXPENSE || ! Installed::settlement() || ! $request->has('paid_by')) {
            return [];
        }
        $pid = (string) $request->input('paid_by');
        if ($pid === '') {
            return ['paid_by' => null];
        }
        $id = WorkspaceMember::query()->where('workspace_id', $workspace->id)->whereHas('user', fn ($q) => $q->where('public_id', $pid))->value('user_id');
        if (! $id) {
            throw ValidationException::withMessages(['paid_by' => __('ledger.errors.member')]);
        }

        return ['paid_by' => $id];
    }

    /** "auto_pay" alone (older forms) still means automatic. */
    private function mode(Request $request, string $kind): string
    {
        $mode = $request->input('mode') ?: ($request->boolean('auto_pay') ? FixedExpenses::AUTO : FixedExpenses::MANUAL);

        return match (true) {
            $mode === FixedExpenses::AUTO => FixedExpenses::AUTO,
            $mode === FixedExpenses::ASK && $kind === PlanEntry::EXPENSE => FixedExpenses::ASK,
            default => FixedExpenses::MANUAL, // an income waits on the dashboard ("Received") anyway
        };
    }

    /**
     * @return array{form: string, count: int, lines: list<array{month: string, amount: string}>}
     */
    private function conflictSummary(string $form, $conflicts, Workspace $workspace): array
    {
        return [
            'form' => $form,
            'count' => $conflicts->count(),
            'lines' => $conflicts->take(3)->map(fn (PlanEntry $e) => [
                'month' => Format::month($e->month),
                'amount' => Format::money((string) $e->amount, $workspace->currency),
            ])->values()->all(),
        ];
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
