<?php

namespace App\Modules\Identity\Services;

use App\Modules\Household\Models\MemberPeriod;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Notifications\AccountDeletedNotification;
use App\Modules\Identity\Notifications\AccountRestoredNotification;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Shared\Audit\SecurityLogger;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Account deletion and data retention:
 * - the user leaves every shared workspace;
 * - workspaces where they are the only member are soft deleted;
 * - the account is disabled at once, can be restored for 30 days (with the
 *   same spaces and roles), then everything is erased (mybudgetway:purge);
 * - an owner of a workspace with other members must transfer it first.
 */
class AccountService
{
    public const GRACE_DAYS = 30;

    /**
     * Shared workspaces the user owns (block deletion until transferred).
     *
     * @return Collection<int, Workspace>
     */
    public function blockingWorkspaces(User $user): Collection
    {
        return Workspace::query()
            ->where('owner_id', $user->id)
            ->whereHas('memberships', fn ($q) => $q->where('user_id', '!=', $user->id))
            ->get();
    }

    public function delete(User $user): void
    {
        DB::transaction(function () use ($user) {
            $owned = Workspace::query()->where('owner_id', $user->id)->get();
            $snapshot = [
                'workspaces' => $owned->pluck('id')->all(),
                'memberships' => WorkspaceMember::query()->where('user_id', $user->id)->get(['workspace_id', 'role', 'joined_at'])
                    ->map(fn ($m) => ['workspace_id' => $m->workspace_id, 'role' => $m->role, 'joined_at' => (string) $m->joined_at])->all(),
            ];
            foreach ($owned as $workspace) {
                // Only-member workspaces: soft delete (erased after the grace period).
                $workspace->delete();
            }

            WorkspaceMember::query()->where('user_id', $user->id)->get()->each->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();

            SecurityLogger::event(SecurityEvent::ACCOUNT_DELETED, $user->id);
            if (! Installed::accountRestore()) {
                $user->delete();

                return;
            }
            // Disabled at once: no session, no "remember me", no login until restored.
            $user->forceFill(['deletion_requested_at' => now(), 'deletion_snapshot' => $snapshot, 'remember_token' => Str::random(60), 'last_workspace_id' => null])->save();
        });
        if ($user->exists && $user->isPendingDeletion()) {
            $this->notify($user, new AccountDeletedNotification($this->restoreUrl($user), $this->erasedOn($user)));
        }
    }

    public function erasedOn(User $user): CarbonImmutable
    {
        return $user->deletion_requested_at->toImmutable()->addDays(self::GRACE_DAYS);
    }

    /** Signed link of the email: opens the restore page until the account is erased. */
    public function restoreUrl(User $user): string
    {
        return URL::temporarySignedRoute('account.restore.link', $this->erasedOn($user), ['user' => $user->public_id]);
    }

    /**
     * Gives the account back, with its own spaces and its place in the shared
     * ones that still exist.
     */
    public function restore(User $user): bool
    {
        if (! $user->isPendingDeletion() || $this->erasedOn($user)->isPast()) {
            return false;
        }
        DB::transaction(function () use ($user) {
            $snapshot = $user->deletion_snapshot ?? [];
            Workspace::onlyTrashed()->whereIn('id', $snapshot['workspaces'] ?? [])->where('owner_id', $user->id)->get()->each->restore();
            foreach ($snapshot['memberships'] ?? [] as $m) {
                $workspace = Workspace::query()->find($m['workspace_id']);
                if (! $workspace || WorkspaceMember::query()->where('workspace_id', $workspace->id)->where('user_id', $user->id)->exists()) {
                    continue;
                }
                WorkspaceMember::create([
                    'workspace_id' => $workspace->id,
                    'user_id' => $user->id,
                    'role' => $workspace->owner_id === $user->id ? WorkspaceMember::OWNER : ($m['role'] === WorkspaceMember::OWNER ? WorkspaceMember::ADMIN : $m['role']),
                    'joined_at' => $m['joined_at'] ?: now(),
                ]);
            }
            $user->forceFill(['deletion_requested_at' => null, 'deletion_snapshot' => null])->save();
            SecurityLogger::event(SecurityEvent::ACCOUNT_RESTORED, $user->id);
        });
        $this->notify($user, new AccountRestoredNotification);

        return true;
    }

    /**
     * Erases the person. When shared accounts rest on what they paid, the row
     * stays without anything personal ("former member"): deleting it would
     * change what the others owe each other.
     */
    private function erase(User $user): void
    {
        $shared = Installed::memberPeriods() && MemberPeriod::query()->where('user_id', $user->id)
            ->whereIn('workspace_id', Workspace::query()->select('id'))->exists();
        if (! $shared) {
            $user->delete();

            return;
        }
        DB::table('sessions')->where('user_id', $user->id)->delete();
        DB::table('password_reset_tokens')->where('email', $user->email)->delete();
        SecurityEvent::query()->where('user_id', $user->id)->delete();
        $user->forceFill([
            'name' => 'Ancien membre · Former member', 'email' => User::ERASED_PREFIX.Str::lower((string) Str::ulid()).'@invalid', 'password' => Str::random(64),
            'email_verified_at' => null, 'two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null,
            'remember_token' => null, 'platform_role' => null, 'deletion_snapshot' => null, 'last_active_at' => null,
        ])->save();
    }

    /** A mail server that refuses the message never blocks the action. */
    private function notify(User $user, Notification $notification): void
    {
        try {
            $user->notify($notification);
        } catch (\Throwable $e) {
            Log::error('Mail could not be sent (account). Check the MAIL_* settings.', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Permanently erases workspaces deleted more than 30 days ago
     * (cascades to every financial row of the workspace).
     */
    public function purge(): int
    {
        $count = 0;
        Workspace::onlyTrashed()->where('deleted_at', '<', now()->subDays(self::GRACE_DAYS))->each(function (Workspace $workspace) use (&$count) {
            Storage::disk('local')->deleteDirectory('goals/'.$workspace->public_id);
            $workspace->forceDelete();
            $count++;
        });

        if (Installed::accountRestore()) {
            User::query()->whereNotNull('deletion_requested_at')->where('deletion_requested_at', '<', now()->subDays(self::GRACE_DAYS))->where('email', 'not like', User::ERASED_PREFIX.'%')->get()->each(fn (User $u) => $this->erase($u));
        }

        return $count;
    }
}
