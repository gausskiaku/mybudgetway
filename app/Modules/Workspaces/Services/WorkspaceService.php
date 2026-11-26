<?php

namespace App\Modules\Workspaces\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Shared\Audit\SecurityLogger;
use App\Modules\Workspaces\Events\WorkspaceCreated;
use App\Modules\Workspaces\Mail\WorkspaceInvitationMail;
use App\Modules\Workspaces\Models\Invitation;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WorkspaceService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(User $owner, array $attributes): Workspace
    {
        return DB::transaction(function () use ($owner, $attributes) {
            $workspace = new Workspace(array_merge([
                'type' => 'personal',
                'currency' => settings('locale.currency') ?: 'CAD',
                'start_month' => now()->startOfMonth()->toDateString(),
                'opening_balance' => '0.00',
            ], $attributes));
            $workspace->owner_id = $owner->id;
            $workspace->save();

            WorkspaceMember::create([
                'workspace_id' => $workspace->id,
                'user_id' => $owner->id,
                'role' => WorkspaceMember::OWNER,
                'joined_at' => now(),
            ]);

            WorkspaceCreated::dispatch($workspace, $owner);

            return $workspace;
        });
    }

    /**
     * Created automatically once the email address is verified.
     * Idempotent: a user gets at most one automatic personal workspace.
     */
    public function ensurePersonalWorkspace(User $user): Workspace
    {
        $existing = Workspace::query()
            ->where('owner_id', $user->id)
            ->where('type', 'personal')
            ->orderBy('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        $workspace = $this->create($user, [
            'name' => __('workspaces.default_personal_name', [], $user->preferredLocale()),
            'type' => 'personal',
        ]);

        $user->forceFill(['last_workspace_id' => $workspace->id])->save();

        return $workspace;
    }

    /**
     * @return array{0: Invitation, 1: string, 2: bool} invitation, the clear token (sent by mail only) and whether the mail left
     */
    public function invite(Workspace $workspace, User $inviter, string $email, string $role): array
    {
        $email = mb_strtolower(trim($email));

        if (! in_array($role, [WorkspaceMember::ADMIN, WorkspaceMember::MEMBER], true)) {
            throw ValidationException::withMessages(['role' => __('workspaces.errors.invalid_role')]);
        }

        $alreadyMember = WorkspaceMember::query()
            ->where('workspace_id', $workspace->id)
            ->whereHas('user', fn ($q) => $q->where('email', $email))
            ->exists();

        if ($alreadyMember) {
            throw ValidationException::withMessages(['email' => __('workspaces.errors.already_member')]);
        }

        $token = Str::random(64);

        $invitation = DB::transaction(function () use ($workspace, $inviter, $email, $role, $token) {
            // A new invitation replaces any pending one for the same address.
            Invitation::query()
                ->where('workspace_id', $workspace->id)
                ->where('email', $email)
                ->whereNull('accepted_at')
                ->delete();

            return Invitation::create([
                'workspace_id' => $workspace->id,
                'email' => $email,
                'role' => $role,
                'token_hash' => Invitation::hashToken($token),
                'expires_at' => now()->addDays(Invitation::TTL_DAYS),
                'invited_by' => $inviter->id,
            ]);
        });

        // A refused mail server must not lose the invitation or answer 500:
        // the inviter is told and can share the link by hand.
        $mailed = true;
        try {
            Mail::to($email)->send(new WorkspaceInvitationMail($invitation, $token, $inviter));
        } catch (\Throwable $e) {
            $mailed = false;
            Log::error('Mail could not be sent (invitation). Check the MAIL_* settings in .env.', [
                'invitation_id' => $invitation->id,
                'mailer' => config('mail.default'),
                'host' => config('mail.mailers.smtp.host'),
                'port' => config('mail.mailers.smtp.port'),
                'scheme' => config('mail.mailers.smtp.scheme'),
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);
        }

        SecurityLogger::audit('invitation.sent', $invitation, ['email', 'role'], $workspace->id);

        return [$invitation, $token, $mailed];
    }

    public function findByToken(string $token): ?Invitation
    {
        return Invitation::query()->where('token_hash', Invitation::hashToken($token))->first();
    }

    /**
     * @throws ValidationException
     */
    public function accept(Invitation $invitation, User $user): Workspace
    {
        if ($invitation->isAccepted()) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.errors.invitation_used')]);
        }
        if ($invitation->isExpired()) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.errors.invitation_expired')]);
        }
        if (mb_strtolower($user->email) !== mb_strtolower($invitation->email)) {
            throw ValidationException::withMessages(['invitation' => __('workspaces.errors.invitation_email_mismatch')]);
        }

        $workspace = Workspace::query()->findOrFail($invitation->workspace_id);

        DB::transaction(function () use ($invitation, $user, $workspace) {
            // Lock the row so the same token cannot be used twice concurrently.
            $locked = Invitation::query()->lockForUpdate()->findOrFail($invitation->id);
            if ($locked->accepted_at !== null) {
                throw ValidationException::withMessages(['invitation' => __('workspaces.errors.invitation_used')]);
            }

            if (! $user->isMemberOf($workspace)) {
                WorkspaceMember::create([
                    'workspace_id' => $workspace->id,
                    'user_id' => $user->id,
                    'role' => $locked->role,
                    'joined_at' => now(),
                ]);
            }

            $locked->forceFill(['accepted_at' => now()])->save();
        });

        $user->forceFill(['last_workspace_id' => $workspace->id])->save();
        SecurityLogger::event(SecurityEvent::INVITATION_ACCEPTED, $user->id);

        return $workspace;
    }

    public function changeRole(Workspace $workspace, WorkspaceMember $member, string $role): void
    {
        if (! in_array($role, [WorkspaceMember::ADMIN, WorkspaceMember::MEMBER], true)) {
            throw ValidationException::withMessages(['role' => __('workspaces.errors.invalid_role')]);
        }

        $member->role = $role;
        $member->save();

        SecurityLogger::event(SecurityEvent::ROLE_CHANGED, $member->user_id);
    }

    public function removeMember(Workspace $workspace, WorkspaceMember $member): void
    {
        DB::transaction(function () use ($workspace, $member) {
            $userId = $member->user_id;
            $member->delete();
            User::query()->where('id', $userId)->where('last_workspace_id', $workspace->id)
                ->update(['last_workspace_id' => null]);
        });
    }

    public function leave(Workspace $workspace, User $user): void
    {
        $member = WorkspaceMember::query()
            ->where('workspace_id', $workspace->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        if ($member->role === WorkspaceMember::OWNER) {
            throw ValidationException::withMessages(['workspace' => __('workspaces.errors.owner_cannot_leave')]);
        }

        $this->removeMember($workspace, $member);
    }

    public function transferOwnership(Workspace $workspace, User $currentOwner, WorkspaceMember $newOwner): void
    {
        if ($newOwner->workspace_id !== $workspace->id || $newOwner->user_id === $currentOwner->id) {
            throw ValidationException::withMessages(['member' => __('workspaces.errors.invalid_new_owner')]);
        }

        DB::transaction(function () use ($workspace, $currentOwner, $newOwner) {
            WorkspaceMember::query()
                ->where('workspace_id', $workspace->id)
                ->where('user_id', $currentOwner->id)
                ->firstOrFail()
                ->update(['role' => WorkspaceMember::ADMIN]);

            $newOwner->update(['role' => WorkspaceMember::OWNER]);

            $workspace->owner_id = $newOwner->user_id;
            $workspace->save();
        });

        SecurityLogger::event(SecurityEvent::OWNERSHIP_TRANSFERRED, $newOwner->user_id);
    }

    /**
     * Soft delete with a 30-day recovery window; purged by mybudgetway:purge.
     */
    public function delete(Workspace $workspace): void
    {
        DB::transaction(function () use ($workspace) {
            User::query()->where('last_workspace_id', $workspace->id)->update(['last_workspace_id' => null]);
            $workspace->delete();
        });
    }
}
