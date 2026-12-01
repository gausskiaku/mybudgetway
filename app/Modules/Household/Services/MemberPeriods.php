<?php

namespace App\Modules\Household\Services;

use App\Modules\Household\Models\MemberPeriod;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\WorkspaceMember;

/**
 * Follows arrivals and departures. The first two people share everything from
 * the beginning (a couple settling in); someone who arrives later only counts
 * from that month, and someone who leaves stops counting after it.
 */
class MemberPeriods
{
    public function joined(WorkspaceMember $member): void
    {
        if (! Installed::memberPeriods()) {
            return;
        }
        $here = fn () => MemberPeriod::query()->where('workspace_id', $member->workspace_id);
        $founder = $here()->distinct()->count('user_id') < 2 && ! $here()->where('user_id', $member->user_id)->exists();
        // Back within the month of departure (or a restored account): the stay goes on.
        $same = $here()->where('user_id', $member->user_id)->whereDate('left_month', now()->startOfMonth()->toDateString())->latest('id')->first();
        if ($same) {
            $same->update(['left_month' => null]);

            return;
        }
        MemberPeriod::create(['workspace_id' => $member->workspace_id, 'user_id' => $member->user_id, 'from_month' => $founder ? null : now()->startOfMonth()->toDateString()]);
    }

    public function left(int $workspaceId, int $userId): void
    {
        if (Installed::memberPeriods()) {
            MemberPeriod::query()->where('workspace_id', $workspaceId)->where('user_id', $userId)->whereNull('left_month')
                ->update(['left_month' => now()->startOfMonth()->toDateString()]);
        }
    }
}
