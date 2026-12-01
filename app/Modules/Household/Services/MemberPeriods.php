<?php

namespace App\Modules\Household\Services;

use App\Modules\Household\Models\MemberPeriod;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\WorkspaceMember;

/**
 * Follows arrivals and departures. The person who created the space counts
 * from the beginning; everyone else from the month they arrive (it can be
 * changed on the Split page: "from the beginning"), until the month they leave.
 */
class MemberPeriods
{
    public function joined(WorkspaceMember $member): void
    {
        if (! Installed::memberPeriods()) {
            return;
        }
        $here = fn () => MemberPeriod::query()->where('workspace_id', $member->workspace_id);
        $founder = ! $here()->exists();
        // Back within the month of departure (or a restored account): the stay goes on.
        $same = $here()->where('user_id', $member->user_id)->whereDate('left_month', now()->startOfMonth()->toDateString())->latest('id')->first();
        if ($same) {
            $same->update(['left_month' => null]);

            return;
        }
        MemberPeriod::create(['workspace_id' => $member->workspace_id, 'user_id' => $member->user_id, 'from_month' => $founder ? null : now()->startOfMonth()->toDateString()]);
    }

    /** Shares the months before the arrival too, or no longer. */
    public function setStart(int $workspaceId, int $userId, bool $fromBeginning): void
    {
        $period = MemberPeriod::query()->where('workspace_id', $workspaceId)->where('user_id', $userId)->orderBy('id')->first();
        $period?->update(['from_month' => $fromBeginning ? null : $period->created_at->startOfMonth()->toDateString()]);
    }

    public function left(int $workspaceId, int $userId): void
    {
        if (Installed::memberPeriods()) {
            MemberPeriod::query()->where('workspace_id', $workspaceId)->where('user_id', $userId)->whereNull('left_month')
                ->update(['left_month' => now()->startOfMonth()->toDateString()]);
        }
    }
}
