<?php

namespace App\Modules\Planning\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Planning\Models\AllowanceLink;
use App\Modules\Planning\Models\Category;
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

        $links = AllowanceLink::query()->with(['member:id,public_id,name', 'category:id,name,icon,color'])
            ->where('workspace_id', $workspace->id)->get();

        return view('planning.allowances', [
            'workspace' => $workspace,
            'links' => $links,
            'members' => User::query()->whereIn('id', WorkspaceMember::query()->where('workspace_id', $workspace->id)->select('user_id'))->orderBy('name')->pluck('name', 'public_id')->all(),
            'categories' => Category::query()->active()->topLevel()->expense()->orderBy('name')->get(),
            'canEdit' => $request->user()->can('editPlan', $workspace),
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

        $this->allowances->link($workspace, $category, $member);

        return back()->with('toast', __('allowance.linked', ['name' => $member->name]));
    }

    public function plan(Request $request, Workspace $workspace, string $link): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $model = $this->resolve($workspace, $link);

        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'amount' => ['required', 'string', 'max:60'],
            'scope' => ['required', Rule::in([PlanningService::SCOPE_MONTH, PlanningService::SCOPE_FORWARD, PlanningService::SCOPE_YEAR])],
        ]);

        $this->allowances->setPlanned($model, CarbonImmutable::parse($data['month'].'-01'), Dec::parseUserAmount($data['amount'], allowZero: true), $data['scope'], $request->user());

        return back()->with('toast', __('planning.saved'));
    }

    public function destroy(Workspace $workspace, string $link): RedirectResponse
    {
        $this->authorize('editPlan', $workspace);
        $this->allowances->unlink($this->resolve($workspace, $link));

        return back()->with('toast', __('allowance.unlinked'));
    }

    private function resolve(Workspace $workspace, string $publicId): AllowanceLink
    {
        return AllowanceLink::query()->where('workspace_id', $workspace->id)->where('public_id', $publicId)->firstOrFail();
    }
}
