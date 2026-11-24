<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\IncomeSource;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Models\RecurringRule;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Planning\Services\RecurringGenerator;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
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
            'opening_balance' => ['nullable', 'string', 'max:60'],
        ]);

        $month = now()->toImmutable()->startOfMonth()->max($workspace->startMonth());

        DB::transaction(function () use ($data, $workspace, $request, $month) {
            if (! empty($data['income_amount'])) {
                $amount = Dec::parseUserAmount($data['income_amount'], 'income_amount');
                $source = IncomeSource::create([
                    'name' => $data['income_name'] ?: __('dashboard.onboarding.default_income'),
                    'member_id' => $workspace->type === 'personal' ? $request->user()->id : null,
                    'frequency' => $data['income_frequency'],
                    'active' => true,
                ]);
                $anchor = CarbonImmutable::parse($data['income_date'] ?? $month->toDateString())->max($workspace->startMonth());
                $rule = RecurringRule::create([
                    'kind' => PlanEntry::INCOME,
                    'income_source_id' => $source->id,
                    'member_id' => $source->member_id,
                    'amount' => $amount,
                    'frequency' => $data['income_frequency'],
                    'interval' => 1,
                    'anchor_date' => $anchor->toDateString(),
                    'created_by' => $request->user()->id,
                ]);
                $this->generator->generate($rule);
            }

            foreach ($data['spend'] ?? [] as $publicId => $raw) {
                if ($raw === null || trim($raw) === '') {
                    continue;
                }
                $category = Category::query()->where('public_id', $publicId)->firstOrFail();
                $amount = Dec::parseUserAmount($raw, "spend.{$publicId}", allowZero: true);
                // From this month to the end of the year; later years via "copy last year".
                $this->planning->setLineTotal($workspace, $category, $month, $amount, PlanningService::SCOPE_FORWARD, $request->user());
            }

            if (! empty($data['opening_balance']) && $request->user()->can('update', $workspace)) {
                $workspace->update([
                    'opening_balance' => Dec::parseUserAmount($data['opening_balance'], 'opening_balance', allowNegative: true),
                ]);
            }
        });

        return redirect()->route('workspace.dashboard', $workspace)->with('toast', __('dashboard.onboarding.done'));
    }
}
