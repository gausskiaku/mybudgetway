<?php

namespace App\Modules\Identity\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Shared\Audit\SecurityLogger;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Account deletion and data retention:
 * - the user leaves every shared workspace;
 * - workspaces where they are the only member are soft deleted and erased
 *   for good after a 30-day grace period (mybudgetway:purge);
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
            foreach ($owned as $workspace) {
                // Only-member workspaces: soft delete (erased after the grace period).
                $workspace->delete();
            }

            WorkspaceMember::query()->where('user_id', $user->id)->delete();
            DB::table('sessions')->where('user_id', $user->id)->delete();

            SecurityLogger::event(SecurityEvent::ACCOUNT_DELETED, $user->id);
            $user->delete();
        });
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

        return $count;
    }
}
