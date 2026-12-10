<?php

namespace App\Modules\Insights\Services;

use App\Modules\Identity\Models\User;
use App\Modules\Insights\Notifications\MonthRecapNotification;
use App\Modules\Planning\Models\MonthClosure;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;

/**
 * Sends the month-end recap to the members of a space when a month is
 * closed. Rules:
 * - every member with a verified, active address who has not turned the
 *   recap off in Settings;
 * - only for a recent month (closing old months one after another to catch
 *   up sends nothing: their PDF stays available in the app);
 * - a month closed again after a reopen is sent as "updated";
 * - a mail problem never blocks the closing: it is logged.
 */
class MonthRecapMailer
{
    /** A month closed more than this many months late gets no email. */
    public const RECENT_MONTHS = 2;

    public static function installed(): bool
    {
        static $ok = null;

        return $ok ??= Schema::hasTable('month_recaps') && Schema::hasColumn('users', 'monthly_recap_pdf');
    }

    public function monthClosed(Workspace $workspace, CarbonImmutable $month, User $by): void
    {
        $ym = $month->format('Y-m');
        if (! self::installed() || ! feature_enabled('month_recap') || ! $this->recent($ym)) {
            return;
        }

        try {
            $recipients = $this->recipients($workspace);
            if ($recipients->isEmpty()) {
                return;
            }
            $updated = $this->remember($workspace, $ym);
            Notification::send($recipients, new MonthRecapNotification($workspace, $ym, (string) $by->name, $updated, $by->id));
        } catch (\Throwable $e) {
            Log::error('Month recap could not be queued.', ['workspace_id' => $workspace->id, 'month' => $ym, 'error' => $e->getMessage()]);
        }
    }

    /**
     * @return Collection<int, User>
     */
    public function recipients(Workspace $workspace): Collection
    {
        return User::query()
            ->whereIn('id', DB::table('workspace_members')->where('workspace_id', $workspace->id)->select('user_id'))
            ->where('monthly_recap', true)
            ->whereNotNull('email_verified_at')
            ->whereNull('suspended_at')
            ->whereNull('deletion_requested_at')
            ->where('email', 'not like', User::ERASED_PREFIX.'%')
            ->get();
    }

    /**
     * Checked when the queued mail goes out.
     */
    public function stillWanted(Workspace $workspace, string $ym, User $user): bool
    {
        $user->refresh();

        return feature_enabled('month_recap')
            && $user->monthly_recap
            && $user->suspended_at === null
            && $user->deletion_requested_at === null
            && DB::table('workspace_members')->where('workspace_id', $workspace->id)->where('user_id', $user->id)->exists()
            && MonthClosure::query()->withoutGlobalScopes()->where('workspace_id', $workspace->id)->whereDate('month', $ym.'-01')->exists();
    }

    private function recent(string $ym): bool
    {
        return $ym >= CarbonImmutable::now()->startOfMonth()->subMonths(self::RECENT_MONTHS)->format('Y-m');
    }

    /**
     * Counts the send; true when this month was already sent before.
     */
    private function remember(Workspace $workspace, string $ym): bool
    {
        $key = ['workspace_id' => $workspace->id, 'month' => $ym.'-01'];
        $row = DB::table('month_recaps')->where($key)->first();
        if ($row) {
            DB::table('month_recaps')->where('id', $row->id)->update(['sends' => $row->sends + 1, 'last_sent_at' => now(), 'updated_at' => now()]);

            return $row->sends > 0;
        }
        DB::table('month_recaps')->insert($key + ['sends' => 1, 'last_sent_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        return false;
    }
}
