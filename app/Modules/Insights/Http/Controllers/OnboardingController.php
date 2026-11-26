<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\LineBuilder;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Sign-up to first insight in three plain questions:
 *  1. What money do you expect each month?
 *  2. What do you plan to spend?
 *  3. How much do you have right now? (skippable)
 */
class OnboardingController extends Controller
{
    public function __construct(private PlanningService $planning, private RecurringGenerator $generator) {}

    public function show(Request $request, Workspace $workspace): View
    {
        $this->authorize('editPlan', $workspace);

        return view('dashboard.onboarding', [
            'workspace' => $workspace,
            'categories' => Category::query()->active()->topLevel()->expense()->orderBy('sort')->limit(15)->get(),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);

        $data = $request->validate([
            'income_name' => ['nullable', 'string', 'max:60'],
            'income_amount' => ['nullable', 'string', 'max:60'],
            'income_frequency' => ['required', Rule::in(['weekly', 'biweekly', 'twice_monthly', 'monthly'])],
            'income_date' => ['nullable', 'date'],
            'spend' => ['array', 'max:30'],
            'spend.*' => ['nullable', 'string', 'max:60'],
            'names' => ['array', 'max:30'],
            'names.*' => ['nullable', 'string', 'max:60'],
            'opening_balance' => ['nullable', 'string', 'max:60'],
            'savings_amount' => ['nullable', 'string', 'max:60'],
            'currency' => ['nullable', Rule::in(Workspace::CURRENCIES)],
        ]);

        // Currency first (only for a new, still empty space).
        if (! empty($data['currency']) && $data['currency'] !== $workspace->currency
            && $request->user()->can('update', $workspace) && ! $workspace->hasFinancialData()) {
            $workspace->update(['currency' => $data['currency']]);
        }

        $month = now()->toImmutable()->startOfMonth()->max($workspace->startMonth());

        DB::transaction(function () use ($data, $workspace, $request, $month) {
            $memberId = $workspace->type === 'personal' ? $workspace->owner_id : null;

            if (! empty($data['income_amount'])) {
                $amount = Dec::parseUserAmount($data['income_amount'], 'income_amount');
                $name = ($data['income_name'] ?? null) ?: __('dashboard.onboarding.default_income');
                $source = IncomeSource::query()->where('name', $name)->first() ?? IncomeSource::create([
                    'name' => $name,
                    'member_id' => $memberId,
                    'frequency' => $data['income_frequency'],
                    'active' => true,
                ]);
                $anchor = CarbonImmutable::parse($data['income_date'] ?? $month->toDateString())->max($workspace->startMonth());
                $this->openEndedRule($workspace, $request, PlanEntry::INCOME, $source, $source->member_id, $amount, $data['income_frequency'], $anchor);
            }

            // Pay yourself first: the monthly saving, before the expenses.
            if (! empty($data['savings_amount'])) {
                $saving = Dec::parseUserAmount($data['savings_amount'], 'savings_amount', allowZero: true);
                if (BigDecimal::of($saving)->isPositive()) {
                    app(LineBuilder::class)->add($workspace, $request->user(), [
                        'type' => 'savings', 'name' => __('planner.general_savings'), 'amount' => $saving,
                        'scope' => LineBuilder::SCOPE_RECURRING, 'month' => $month,
                    ]);
                }
            }

            // Every planned expense becomes an open-ended monthly recurring item,
            // generated over the standard horizon and extended by the scheduler,
            // exactly like the Recurring module (no 2-month cliff).
            $this->renameCategories($data['names'] ?? []);

            // A category left at 0 (or empty) is not needed: it is archived, as soon as
            // at least one amount was given (it can be restored on the Categories page).
            $unused = [];
            $planned = 0;
            foreach ($data['spend'] ?? [] as $publicId => $raw) {
                $category = Category::query()->where('public_id', $publicId)->firstOrFail();
                $amount = $raw === null || trim($raw) === '' ? '0' : Dec::parseUserAmount($raw, "spend.{$publicId}", allowZero: true);
                if (BigDecimal::of($amount)->isZero()) {
                    $unused[] = $category;

                    continue;
                }
                $planned++;
                $this->openEndedRule($workspace, $request, PlanEntry::EXPENSE, $category, $memberId, $amount, 'monthly', $month);
            }
            if ($planned > 0) {
                $this->archiveUnused($unused);
            }

            if (! empty($data['opening_balance']) && $request->user()->can('update', $workspace)) {
                $workspace->update([
                    'opening_balance' => Dec::parseUserAmount($data['opening_balance'], 'opening_balance', allowNegative: true),
                ]);
            }
        });

        return redirect()->route('workspace.dashboard', $workspace)->with('toast', __('dashboard.onboarding.done'));
    }

    /**
     * Default categories renamed during set-up ("Transportation" -> "Gas").
     * A custom name replaces the translated default in every language.
     *
     * @param  array<string, string|null>  $names
     */
    private function renameCategories(array $names): void
    {
        foreach ($names as $publicId => $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $category = Category::query()->where('public_id', $publicId)->first();
            if ($category && $name !== $category->name) {
                $category->update(['name' => $name, 'system_key' => null]);
            }
        }
    }

    /**
     * Archives categories that are not used yet (no plan line, no transaction).
     *
     * @param  list<Category>  $categories
     */
    private function archiveUnused(array $categories): void
    {
        foreach ($categories as $category) {
            $used = PlanEntry::query()->where('category_id', $category->id)->exists()
                || DB::table('transactions')->whereNull('deleted_at')->where('category_id', $category->id)->exists()
                || RecurringRule::query()->where('category_id', $category->id)->whereNull('end_date')->exists();
            if (! $used && $category->archived_at === null) {
                $category->update(['archived_at' => now()]);
            }
        }
    }

    /**
     * Creates the line's open-ended recurring item, or updates the existing
     * one (running the onboarding again never duplicates lines). Lines that
     * were planned by hand in those months are replaced, not added to.
     */
    private function openEndedRule(Workspace $workspace, Request $request, string $kind, Model $target, ?int $memberId, string $amount, string $frequency, CarbonImmutable $anchor): RecurringRule
    {
        $column = $kind === PlanEntry::INCOME ? 'income_source_id' : 'category_id';
        $rule = RecurringRule::query()->where('kind', $kind)->where($column, $target->getKey())
            ->where('member_id', $memberId)->whereNull('end_date')->whereNull('paused_at')->first();

        if ($rule) {
            $rule->update(['amount' => $amount, 'frequency' => $frequency]);
            $this->generator->replaceManual($rule, $this->generator->manualConflicts($rule, $anchor->startOfMonth()), $request->user());
            $this->generator->regenerateFuture($rule, $anchor->startOfMonth()->max(CarbonImmutable::now()->startOfMonth()));

            return $rule;
        }

        $rule = RecurringRule::create([
            'kind' => $kind,
            'category_id' => $kind === PlanEntry::EXPENSE ? $target->getKey() : null,
            'income_source_id' => $kind === PlanEntry::INCOME ? $target->getKey() : null,
            'member_id' => $memberId,
            'amount' => $amount,
            'frequency' => $frequency,
            'interval' => 1,
            'anchor_date' => $anchor->toDateString(),
            'created_by' => $request->user()->id,
        ]);
        $this->generator->replaceManual($rule, $this->generator->manualConflicts($rule), $request->user());
        $this->generator->generate($rule);

        return $rule;
    }
}
