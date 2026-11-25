<?php

namespace App\Modules\Workspaces\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Workspaces\Models\Invitation;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use App\Modules\Workspaces\Services\WorkspaceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MemberController extends Controller
{
    public function __construct(private WorkspaceService $service) {}

    public function index(Request $request, Workspace $workspace): View
    {
        $this->authorize('view', $workspace);

        $members = WorkspaceMember::query()
            ->with('user:id,public_id,name,email')
            ->where('workspace_id', $workspace->id)
            ->orderByRaw("FIELD(role, 'owner', 'admin', 'member')")
            ->get();

        $invitations = $request->user()->can('manageMembers', $workspace)
            ? Invitation::query()->where('workspace_id', $workspace->id)->whereNull('accepted_at')
                ->where('expires_at', '>', now())->latest()->get()
            : collect();

        return view('workspaces.members', compact('workspace', 'members', 'invitations'));
    }

    public function updateRole(Request $request, Workspace $workspace, string $member): RedirectResponse
    {
        $target = $this->resolveMember($workspace, $member);
        $this->authorize('manageMember', [$workspace, $target]);

        $data = $request->validate(['role' => ['required', Rule::in([WorkspaceMember::ADMIN, WorkspaceMember::MEMBER])]]);
        $this->service->changeRole($workspace, $target, $data['role']);

        return back()->with('toast', __('workspaces.members.role_updated'));
    }

    public function destroy(Workspace $workspace, string $member): RedirectResponse
    {
        $target = $this->resolveMember($workspace, $member);
        $this->authorize('manageMember', [$workspace, $target]);

        $this->service->removeMember($workspace, $target);

        return back()->with('toast', __('workspaces.members.removed'));
    }

    public function leave(Request $request, Workspace $workspace): RedirectResponse
    {
        if (! $request->user()->can('leave', $workspace)) {
            return back()->withErrors(['workspace' => __('workspaces.errors.owner_cannot_leave')]);
        }

        $this->service->leave($workspace, $request->user());

        return redirect()->route('app')->with('toast', __('workspaces.members.left'));
    }

    public function transfer(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('transferOwnership', $workspace);

        $data = $request->validate(['member' => ['required', 'string', 'size:26']]);
        $target = $this->resolveMember($workspace, $data['member']);

        $this->service->transferOwnership($workspace, $request->user(), $target);

        return back()->with('toast', __('workspaces.members.transferred'));
    }

    /**
     * Members are addressed by the user's public id; the lookup is always
     * restricted to the workspace in the URL.
     */
    private function resolveMember(Workspace $workspace, string $userPublicId): WorkspaceMember
    {
        return WorkspaceMember::query()
            ->where('workspace_id', $workspace->id)
            ->whereHas('user', fn ($q) => $q->where('public_id', $userPublicId))
            ->firstOrFail();
    }
}
