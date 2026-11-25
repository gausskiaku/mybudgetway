<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Planning\Models\Category;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Services\AllowanceService;
use App\Modules\Planning\Services\PlanningService;
use App\Modules\Shared\Support\Dec;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AllowanceController extends Controller
{
    public function __construct(private AllowanceService $allowances) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $links = AllowanceLink::query()->with(['member:id,public_id,name', 'category', 'personal:id,currency'])
            ->where('workspace_id', $workspace->id)->get();
        $month = CarbonImmutable::now()->startOfMonth()->toDateString();
        $planned = PlanEntry::query()->where('kind', PlanEntry::EXPENSE)->whereDate('month', $month)
            ->whereIn('category_id', $links->pluck('category_id'))->get()
            ->mapWithKeys(fn ($e) => [$e->category_id.'-'.$e->member_id => (string) $e->amount]);

        $user = $request->user();
        $manager = in_array($user->roleIn($workspace), [WorkspaceMember::OWNER, WorkspaceMember::ADMIN], true);

        return view('planning.allowances', [
            'workspace' => $workspace,
            'links' => $links,
            'planned' => $planned,
            // Links whose allowance is not (or no longer) repeated every month.
            'notRecurring' => $links->filter(fn ($l) => $l->status !== AllowanceLink::DECLINED && ! $this->allowances->recurringRule($l))->pluck('id')->all(),
            // Owners and admins may propose for anyone; a member only for themself.
            'members' => $manager
                ? User::query()->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))->orderBy('name')->pluck('name', 'public_id')->all()
                : [$user->public_id => $user->name],
            'categories' => Category::query()->active()->topLevel()->expense()->orderBy('name')->get(),
            'canEdit' => $user->can('editPlan', $workspace),
        ]);
    }

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        abort_if($workspace->type === 'personal', 404);

        $data = $request->validate([
            'member' => ['required', 'string', 'size:26'],
            'category' => ['required', 'string', 'size:26'],
        ]);

        $member = User::query()->where('public_id', $data['member'])
            ->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))->firstOrFail();
        $category = Category::query()->where('public_id', $data['category'])->firstOrFail();

        $link = $this->allowances->propose($workspace, $category, $member, $request->user());

        return back()->with('toast', $link->status === AllowanceLink::ACTIVE
            ? __('allowance.already_linked', ['name' => $member->name])
            : __('allowance.proposed', ['name' => $member->name]));
    }

    public function plan(Request $request, Workspace $workspace, string $link): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $model = $this->resolve($workspace, $link);

        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'string', 'max:60'],
            'scope' => ['required', Rule::in([AllowanceService::SCOPE_RECURRING, PlanningService::SCOPE_MONTH, PlanningService::SCOPE_FORWARD, PlanningService::SCOPE_YEAR])],
        ]);

        $this->allowances->setPlanned($model, CarbonImmutable::parse($data['month'].'-01'), Dec::parseUserAmount($data['amount'], allowZero: true), $data['scope'], $request->user());

        return back()->with('toast', __('planning.saved'));
    }

    /**
     * An allowance planned only up to some month continues every month.
     */
    public function extend(Request $request, Workspace $workspace, string $link): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $rule = $this->allowances->extendMonthly($this->resolve($workspace, $link), $request->user());

        return back()->with('toast', $rule ? __('allowance.extended') : __('allowance.nothing_to_extend'));
    }

    public function destroy(Request $request, Workspace $workspace, string $link): RedirectResponse
    {
        $model = $this->resolve($workspace, $link);
        // Household editors, or the member themself, may stop the link.
        abort_unless($request->user()->can('editPlan', $workspace) || $model->member_id === $request->user()->id, 403);
        $this->allowances->unlink($model);

        return back()->with('toast', __('allowance.unlinked'));
    }

    private function resolve(Workspace $workspace, string $publicId): AllowanceLink
    {
        return AllowanceLink::query()->where('workspace_id', $workspace->id)->where('public_id', $publicId)->firstOrFail();
    }
}
