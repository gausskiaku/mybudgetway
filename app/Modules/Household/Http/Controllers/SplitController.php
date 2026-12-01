<?php

namespace App\Modules\Household\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Engine\Split;
use App\Modules\Household\Models\HouseholdSettlement;
use App\Modules\Household\Models\MemberPeriod;
use App\Modules\Household\Services\MemberPeriods;
use App\Modules\Household\Services\SplitService;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * "Foyer": the sharing rule of a shared space and who owes what each month.
 */
class SplitController extends Controller
{
    public function __construct(private SplitService $split) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);
        abort_unless(Installed::split() && $workspace->type !== 'personal', 404);
        $raw = (string) $request->query('month', '');
        $current = CarbonImmutable::today()->format('Y-m');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $raw) ? min(max($raw, $workspace->startMonth()->format('Y-m')), $current) : $current;

        return view('household.index', [
            'workspace' => $workspace,
            'month' => $month,
            'data' => $this->split->month($workspace, $month),
            'rule' => $this->split->rule($workspace),
            'members' => $this->split->members($workspace),
            'starts' => Installed::memberPeriods() ? MemberPeriod::query()->where('workspace_id', $workspace->id)->whereNull('left_month')->orderBy('id')->get()->unique('user_id')->keyBy('user_id') : collect(),
            'canEdit' => $request->user()->can('editPlan', $workspace),
            'canSettle' => $request->user()->can('createTransaction', $workspace),
        ]);
    }

    public function updateRule(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        abort_unless(Installed::split() && $workspace->type !== 'personal', 404);
        $data = $request->validate([
            'mode' => ['required', Rule::in(Split::MODES)],
            'values' => ['nullable', 'array'],
            'values.*' => ['nullable', 'string', 'max:60'],
        ]);
        $this->split->saveRule($workspace, $data['mode'], $data['values'] ?? []);

        return back()->with('toast', __('household.rule_saved'));
    }

    public function start(Request $request, Workspace $workspace, string $member): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        abort_unless(Installed::memberPeriods() && $workspace->type !== 'personal', 404);
        $user = $this->split->members($workspace)->firstWhere('public_id', $member);
        abort_unless($user !== null && $user->id !== $workspace->owner_id, 404);
        app(MemberPeriods::class)->setStart($workspace->id, $user->id, $request->boolean('beginning'));

        return back()->with('toast', __('common.saved'));
    }

    public function settle(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);
        abort_unless(Installed::split() && $workspace->type !== 'personal', 404);
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $count = $this->split->settle($workspace, $request->user(), $data['month']);

        return back()->with('toast', $count > 0 ? __('household.settled') : __('household.nothing_to_settle'));
    }

    public function destroySettlement(Request $request, Workspace $workspace, HouseholdSettlement $settlement): RedirectResponse
    {
        $this->authorize('createTransaction', $workspace);
        $settlement->delete();

        return back()->with('toast', __('common.deleted'));
    }
}
