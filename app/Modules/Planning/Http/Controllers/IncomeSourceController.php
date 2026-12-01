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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
            // Reactivation is prefilled with the last amount and the first month it can resume.
            'resume' => $sources->filter(fn ($s) => ! $s->active || $s->archived_from)->mapWithKeys(fn ($s) => [$s->id => [
                'month' => max(now()->format('Y-m'), $s->archived_from ? CarbonImmutable::parse($s->archived_from)->format('Y-m') : ''),
                'amount' => (string) (($rules[$s->id] ?? collect())->sortByDesc('anchor_date')->first()?->amount ?? PlanEntry::query()->where('income_source_id', $s->id)->orderByDesc('month')->value('amount') ?? ''),
            ]])->all(),
            'nextPays' => $rules->map(fn ($list) => $list->reject(fn ($r) => $r->isPaused())
                ->flatMap(fn ($r) => array_slice($this->generator->occurrences($r, CarbonImmutable::today(), CarbonImmutable::today()->addMonths(13)), 0, 4))
                ->sort()->take(4)->values()),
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

        $data = $request->validateWithBag('newIncome', [
            'name' => ['required', 'string', 'max:60'],
            'member' => ['nullable', 'string', 'size:26'],
            'frequency' => ['required', Rule::in(IncomeSource::FREQUENCIES)],
            // An income always comes with its amount (no empty line in the plan).
            'amount' => ['required', 'string', 'max:60'],
            'anchor_date' => ['required', 'date'],
            'second_day' => ['nullable', 'integer', 'between:1,31'],
        ]);

        $memberId = $this->memberId($workspace, $data['member'] ?? null);
        try {
            $amount = Dec::parseUserAmount($data['amount']);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages($e->errors())->errorBag('newIncome');
        }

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
                    'second_day' => $data['frequency'] === 'twice_monthly' ? ($data['second_day'] ?? null) : null,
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

        $data = $request->validateWithBag('income_'.$incomeSource->public_id, [
            'name' => ['required', 'string', 'max:60'],
            'member' => ['nullable', 'string', 'size:26'],
        ]);

        // Name and person only: stopping or resuming an income goes through
        // Archive / Reactivate, which ask from when (and for how much).
        $incomeSource->update([
            'name' => $data['name'],
            'member_id' => $this->memberId($workspace, $data['member'] ?? null),
        ]);

        return back()->with('toast', __('common.saved'));
    }

    /**
     * The pay day: the next real date sets the weekday and, every two weeks,
     * which weeks (even or odd). Past receipts are kept.
     */
    public function schedule(Request $request, Workspace $workspace, IncomeSource $incomeSource): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $bag = 'schedule_'.$incomeSource->public_id;
        $data = $request->validateWithBag($bag, [
            'next_date' => ['required', 'date', 'after_or_equal:today', 'before:'.now()->addYear()->toDateString()],
            'frequency' => ['required', Rule::in(RecurringRule::FREQUENCIES)],
            'amount' => ['required', 'string', 'max:60'],
            'second_day' => ['nullable', 'integer', 'between:1,31'],
        ]);
        try {
            $amount = Dec::parseUserAmount($data['amount']);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages($e->errors())->errorBag($bag);
        }
        $next = CarbonImmutable::parse($data['next_date'])->max($workspace->startMonth());
        $rules = $this->currentRules($incomeSource);

        DB::transaction(function () use ($rules, $incomeSource, $next, $data, $amount, $request) {
            // Several items for the same pay: the latest carries on, the others stop.
            $main = $rules->pop();
            foreach ($rules as $other) {
                $this->generator->deleteFuture($other, CarbonImmutable::now()->startOfMonth());
                $other->update(['end_date' => CarbonImmutable::today()->subDay()->max($other->anchor_date)->toDateString()]);
            }
            $incomeSource->update(['frequency' => $data['frequency']]);
            if ($main) {
                $this->generator->changeSchedule($main, $next, $data['frequency'], $amount, isset($data['second_day']) ? (int) $data['second_day'] : null);

                return;
            }
            $rule = RecurringRule::create([
                'kind' => PlanEntry::INCOME, 'income_source_id' => $incomeSource->id, 'member_id' => $incomeSource->member_id,
                'amount' => $amount, 'frequency' => $data['frequency'], 'interval' => 1,
                'anchor_date' => $next->toDateString(), 'created_by' => $request->user()->id,
                'second_day' => $data['frequency'] === 'twice_monthly' ? ($data['second_day'] ?? null) : null,
            ]);
            $this->generator->replaceManual($rule, $this->generator->manualConflicts($rule), $request->user());
            $this->generator->generate($rule);
        });

        return back()->with('toast', __('planning.pay.saved', ['date' => Format::date($next)]));
    }

    private function currentRules(IncomeSource $source): Collection
    {
        return RecurringRule::query()->where('income_source_id', $source->id)->whereNull('paused_at')
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', now()->toDateString()))->orderBy('id')->get();
    }

    /**
     * Archive from a month: the income stops being planned from that month on
     * and disappears from planning from then; earlier months keep their history.
     */
    public function archive(Request $request, Workspace $workspace, IncomeSource $incomeSource): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validateWithBag('archive_'.$incomeSource->public_id, ['month' => ['required', 'date_format:Y-m']]);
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

    /**
     * Reactivate an archived income: from which month, for how much. The
     * income is planned again from that month (a new recurring item on the
     * same day of the month, or once for an irregular income).
     */
    public function restore(Request $request, Workspace $workspace, IncomeSource $incomeSource): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $data = $request->validateWithBag('restore_'.$incomeSource->public_id, [
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'string', 'max:60'],
        ]);
        $from = CarbonImmutable::parse($data['month'].'-01')->max($workspace->startMonth());
        try {
            $amount = Dec::parseUserAmount($data['amount']);
        } catch (ValidationException $e) {
            throw ValidationException::withMessages($e->errors())->errorBag('restore_'.$incomeSource->public_id);
        }
        $last = RecurringRule::query()->where('income_source_id', $incomeSource->id)->orderByDesc('anchor_date')->first();

        DB::transaction(function () use ($incomeSource, $from, $amount, $last, $request, $workspace) {
            $incomeSource->update(['active' => true, 'archived_from' => null]);
            if ($incomeSource->frequency === 'irregular') {
                app(PlanningService::class)->setLineTotal($workspace, $incomeSource, $from, $amount, PlanningService::SCOPE_MONTH, $request->user());

                return;
            }
            $day = $last ? (int) $last->anchor_date->day : 1;
            $anchor = $from->setDay(min($day, $from->daysInMonth));
            $second = null;
            if ($last?->frequency === 'twice_monthly') {
                // Both days of the first month, whichever was the anchor.
                [$one, $second] = RecurringGenerator::twiceDays($last->anchor_date->day, $last->second_day);
                $anchor = $from->setDay(min($one, $from->daysInMonth));
            }
            $rule = RecurringRule::create([
                'kind' => PlanEntry::INCOME,
                'income_source_id' => $incomeSource->id,
                'member_id' => $incomeSource->member_id,
                'amount' => $amount,
                'frequency' => $last->frequency ?? ($incomeSource->frequency === 'irregular' ? 'monthly' : $incomeSource->frequency),
                'interval' => 1,
                'anchor_date' => $anchor->toDateString(),
                'second_day' => $second,
                'created_by' => $request->user()->id,
                'auto_pay' => (bool) ($last->auto_pay ?? false),
            ]);
            $this->generator->generate($rule);
        });

        return back()->with('toast', __('planning.income_restored', ['month' => Format::month($from), 'amount' => Format::money($amount, $workspace->currency)]));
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
