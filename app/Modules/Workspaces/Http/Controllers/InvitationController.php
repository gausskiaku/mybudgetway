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
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvitationController extends Controller
{
    public function __construct(private WorkspaceService $service) {}

    public function store(Request $request, Workspace $workspace): RedirectResponse
    {
        $this->authorize('manageMembers', $workspace);

        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in([WorkspaceMember::ADMIN, WorkspaceMember::MEMBER])],
        ]);

        [, $token, $mailed] = $this->service->invite($workspace, $request->user(), $data['email'], $data['role']);

        if (! $mailed) {
            return back()->with('toast', __('workspaces.invitations.mail_failed', ['url' => route('invitations.show', $token)]));
        }

        return back()->with('toast', __('workspaces.invitations.sent'));
    }

    public function destroy(Workspace $workspace, Invitation $invitation): RedirectResponse
    {
        $this->authorize('manageMembers', $workspace);
        $invitation->delete();

        return back()->with('toast', __('workspaces.invitations.revoked'));
    }

    /**
     * Landing page of the link in the email. Guests are asked to log in or
     * create an account; the token waits in their session meanwhile.
     */
    public function show(Request $request, string $token): View
    {
        $invitation = $this->service->findByToken($token);

        $state = match (true) {
            $invitation === null => 'invalid',
            $invitation->isAccepted() => 'used',
            $invitation->isExpired() => 'expired',
            default => 'pending',
        };

        // Already in the space (e.g. the person who accepted it): just open it.
        if ($invitation && $request->user() && $invitation->workspace && $request->user()->isMemberOf($invitation->workspace)) {
            $state = 'member';
        }

        if ($state === 'pending' && ! $request->user()) {
            $request->session()->put('invitation_token', $token);
        }

        return view('workspaces.invitation', [
            'state' => $state,
            'token' => $token,
            'invitation' => $invitation,
            'workspaceName' => in_array($state, ['pending', 'member'], true) ? $invitation->workspace?->name : null,
            'inviterName' => $state === 'pending' ? $invitation->inviter?->name : null,
            'emailMatches' => $request->user() && $invitation
                && mb_strtolower($request->user()->email) === mb_strtolower($invitation->email),
        ]);
    }

    /**
     * An invitation waiting for my own verified address, accepted from the
     * overview (the email may be lost or opened on another device).
     */
    public function acceptMine(Request $request, string $invitation): RedirectResponse
    {
        $mine = Invitation::query()->pendingFor($request->user())->where('public_id', $invitation)->firstOrFail();
        $workspace = $this->service->accept($mine, $request->user());

        return redirect()->route('workspace.dashboard', $workspace)
            ->with('toast', __('workspaces.invitations.accepted', ['name' => $workspace->name]));
    }

    public function accept(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->service->findByToken($token);
        if (! $invitation) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.errors.invitation_invalid')]);
        }

        $workspace = $this->service->accept($invitation, $request->user());
        $request->session()->forget('invitation_token');

        return redirect()->route('workspace.dashboard', $workspace)
            ->with('toast', __('workspaces.invitations.accepted', ['name' => $workspace->name]));
    }
}
