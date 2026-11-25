<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Support\Dec;
use App\Modules\Shared\Support\Format;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class IncomeSourceController extends Controller
{
    public function __construct(private RecurringGenerator $generator) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $sources = IncomeSource::query()->with('member:id,public_id,name')->orderByDesc('active')->orderBy('name')->get();
        $rules = RecurringRule::query()->where('kind', PlanEntry::INCOME)->get()->groupBy('income_source_id');

        return view('planning.income', [
            'workspace' => $workspace,
            'sources' => $sources,
            'rules' => $rules,
            'members' => $this->members($workspace),
            'canEdit' => $request->user()->can('editPlan', $workspace),
        ]);
    }

    /**
     * "What money do you expect?" — creates the source and, when a regular
     * frequency and amount are given, the recurring rule that plans it.
     */
    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'member' => ['nullable', 'string', 'size:26'],
            'frequency' => ['required', Rule::in(IncomeSource::FREQUENCIES)],
            // An income always comes with its amount (no empty line in the plan).
            'amount' => ['required', 'string', 'max:60'],
            'anchor_date' => ['required', 'date'],
        ]);

        $memberId = $this->memberId($workspace, $data['member'] ?? null);
        $amount = Dec::parseUserAmount($data['amount']);

        DB::transaction(function () use ($data, $memberId, $amount, $request, $workspace) {
            $source = IncomeSource::create([
                'name' => $data['name'],
                'member_id' => $memberId,
                'frequency' => $data['frequency'],
                'active' => true,
            ]);

            $anchor = CarbonImmutable::parse($data['anchor_date'])->max($workspace->startMonth());
            if ($data['frequency'] === 'irregular') {
                // Irregular: planned once, in the month given.
                app(PlanningService::class)->setLineTotal($workspace, $source, $anchor->startOfMonth(), $amount, PlanningService::SCOPE_MONTH, $request->user());
            } else {
                $rule = RecurringRule::create([
                    'kind' => PlanEntry::INCOME,
                    'income_source_id' => $source->id,
                    'member_id' => $memberId,
                    'amount' => $amount,
                    'frequency' => $data['frequency'],
                    'interval' => 1,
                    'anchor_date' => $anchor->toDateString(),
                    'created_by' => $request->user()->id,
                ]);
                $this->generator->generate($rule);
            }
        });

        return back()->with('toast', __('planning.income_created'));
    }

    public function update(Request $request, Workspace $workspace, IncomeSource $incomeSource): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'member' => ['nullable', 'string', 'size:26'],
        ]);

        $incomeSource->update([
            'name' => $data['name'],
            'member_id' => $this->memberId($workspace, $data['member'] ?? null),
            'active' => $request->boolean('active'),
        ]);

        // A deactivated source stops producing future plan entries.
        if (! $incomeSource->active) {
            RecurringRule::query()->where('income_source_id', $incomeSource->id)->whereNull('paused_at')->get()
                ->each(function (RecurringRule $rule) {
                    $rule->update(['paused_at' => now()]);
                    $this->generator->deleteFuture($rule, now()->toImmutable()->startOfMonth()->addMonth());
                });
        }

        return back()->with('toast', __('common.saved'));
    }

    /**
     * @return array<string, string> public id => name
     */
    /**
     * Archive from a month: the income stops being planned from that month on
     * and disappears from planning from then; earlier months keep their history.
     */
    public function archive(Request $request, Workspace $workspace, IncomeSource $incomeSource): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $from = CarbonImmutable::parse($data['month'].'-01')->max($workspace->startMonth());

        DB::transaction(function () use ($incomeSource, $from) {
            $incomeSource->update(['active' => false, 'archived_from' => $from->toDateString()]);
            RecurringRule::query()->where('income_source_id', $incomeSource->id)->get()->each(function (RecurringRule $rule) use ($from) {
                if ($rule->end_date === null || $rule->end_date->gte($from)) {
                    $rule->update(['end_date' => $from->subDay()->max($rule->anchor_date)->toDateString()]);
                }
                $this->generator->deleteFuture($rule, $from);
            });
            PlanEntry::query()->where('income_source_id', $incomeSource->id)->whereNull('recurring_rule_id')
                ->whereDate('month', '>=', $from->toDateString())
                ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('transactions')->whereColumn('transactions.plan_entry_id', 'plan_entries.id'))
                ->get()->each->delete();
        });

        return back()->with('toast', __('planning.income_archived', ['month' => Format::month($from)]));
    }

    public function restore(Workspace $workspace, IncomeSource $incomeSource): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $incomeSource->update(['active' => true, 'archived_from' => null]);

        return back()->with('toast', __('common.saved'));
    }

    /**
     * Delete only an income that was never received; otherwise archive it.
     */
    public function destroy(Workspace $workspace, IncomeSource $incomeSource): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $used = DB::table('transactions')->whereNull('deleted_at')
            ->whereIn('plan_entry_id', PlanEntry::query()->where('income_source_id', $incomeSource->id)->select('id'))->exists();
        if ($used) {
            return back()->withErrors(['income' => __('planning.errors.income_has_transactions')]);
        }
        $incomeSource->delete();

        return back()->with('toast', __('planning.income_deleted'));
    }

    private function members(Workspace $workspace): array
    {
        return User::query()->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))
            ->orderBy('name')->pluck('name', 'public_id')->all();
    }

    private function memberId(Workspace $workspace, ?string $publicId): ?int
    {
        if ($workspace->type === 'personal') {
            return $workspace->owner_id;
        }
        if (! $publicId) {
            return null;
        }

        return User::query()->where('public_id', $publicId)
            ->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))
            ->firstOrFail()->id;
    }
}
