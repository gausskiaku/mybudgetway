<?php

namespace App\Modules\Admin;

use App\Modules\Platform\Contracts\UsageCounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Platform statistics for the admin: counts and rates only, aggregated over
 * all people. Never an amount, a name, a description or a per-person figure.
 * Feature usage comes from the financial side as plain integers (UsageCounts).
 */
class Statistics
{
    public const PERIODS = ['7d' => 7, '30d' => 30, '90d' => 90, '12m' => 365];

    public function __construct(private UsageCounts $usage) {}

    /**
     * @return array<string, mixed>
     */
    public function compute(string $period, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $period = array_key_exists($period, self::PERIODS) ? $period : '30d';
        $from = $period === '12m' ? $now->subMonths(12)->startOfDay() : $now->subDays(self::PERIODS[$period])->startOfDay();
        $previousFrom = $period === '12m' ? $from->subMonths(12) : $from->subDays(self::PERIODS[$period]);

        $users = DB::table('users');
        $total = (clone $users)->count();
        $verified = (clone $users)->whereNotNull('email_verified_at')->count();

        $dau = $this->activeSince($now->startOfDay());
        $wau = $this->activeSince($now->subDays(6)->startOfDay());
        $mau = $this->activeSince($now->subDays(29)->startOfDay());
        $activeInPeriod = $this->activeSince($from);

        $signups = (clone $users)->where('created_at', '>=', $from)->count();
        $signupsBefore = (clone $users)->where('created_at', '>=', $previousFrom)->where('created_at', '<', $from)->count();

        $memberCounts = DB::table('workspace_members')->select('workspace_id', DB::raw('COUNT(*) as n'))->groupBy('workspace_id');
        $shared = DB::query()->fromSub($memberCounts, 'm')->where('n', '>', 1);
        $sharedCount = (clone $shared)->count();
        $sharedMembers = (int) (clone $shared)->sum('n');   // member counts, not money

        $invitations = DB::table('invitations')->where('created_at', '>=', $from);
        $sent = (clone $invitations)->count();
        $accepted = (clone $invitations)->whereNotNull('accepted_at')->count();
        $expired = (clone $invitations)->whereNull('accepted_at')->where('expires_at', '<', $now)->count();

        $usage = $this->usage->usage($from) + [
            'exports' => DB::table('audit_logs')->where('created_at', '>=', $from)
                ->where(fn ($q) => $q->where('action', 'like', 'export.%')->orWhere('action', 'account.export'))->count(),
        ];
        $adoption = [];
        foreach ($this->usage->adoption($from) as $feature => $count) {
            $adoption[$feature] = ['users' => $count, 'pct' => $this->pct($count, $activeInPeriod)];
        }

        return [
            'period' => $period,
            'from' => $from->toDateString(),
            'to' => $now->toDateString(),
            'users' => [
                'total' => $total,
                'verified' => $verified,
                'unverified' => $total - $verified,
                'suspended' => (clone $users)->whereNotNull('suspended_at')->count(),
                'admins' => (clone $users)->where('platform_role', 'admin')->count(),
                'verification_rate' => $this->pct($verified, $total),
                'multi_workspace' => DB::query()->fromSub(
                    DB::table('workspace_members')->select('user_id')->groupBy('user_id')->havingRaw('COUNT(*) > 1'), 'x')->count(),
            ],
            'active' => [
                'dau' => $dau, 'wau' => $wau, 'mau' => $mau,
                'stickiness' => $this->pct($dau, $mau),
                'in_period' => $activeInPeriod,
            ],
            'signups' => [
                'count' => $signups,
                'previous' => $signupsBefore,
                'trend' => $signupsBefore > 0 ? round(($signups - $signupsBefore) * 100 / $signupsBefore, 1) : null,
                'series' => $this->signupSeries($period, $from, $now),
            ],
            'workspaces' => [
                'total' => DB::table('workspaces')->count(),
                'by_type' => DB::table('workspaces')->select('type', DB::raw('COUNT(*) as n'))->groupBy('type')->orderBy('type')->pluck('n', 'type')->map(fn ($n) => (int) $n)->all(),
                'shared' => $sharedCount,
                'avg_members_shared' => $sharedCount > 0 ? round($sharedMembers / $sharedCount, 1) : null,
            ],
            'invitations' => [
                'sent' => $sent,
                'accepted' => $accepted,
                'expired' => $expired,
                'acceptance_rate' => $this->pct($accepted, $sent),
            ],
            'usage' => $usage,
            'adoption' => $adoption,
            'languages' => DB::table('users')->select('locale', DB::raw('COUNT(*) as n'))->groupBy('locale')->orderByDesc('n')->pluck('n', 'locale')->map(fn ($n) => (int) $n)->all(),
            'currencies' => DB::table('workspaces')->select('currency', DB::raw('COUNT(*) as n'))->groupBy('currency')->orderByDesc('n')->pluck('n', 'currency')->map(fn ($n) => (int) $n)->all(),
            // Installs of the app on a phone are not tracked (no analytics).
            'pwa_installs' => null,
            'contact' => [
                'received' => DB::table('contact_messages')->where('created_at', '>=', $from)->count(),
                'handled' => DB::table('contact_messages')->where('created_at', '>=', $from)->whereNotNull('handled_at')->count(),
                'open' => DB::table('contact_messages')->whereNull('handled_at')->count(),
            ],
            'cohorts' => $this->cohorts($now),
        ];
    }

    /**
     * Flat rows (section, metric, value) for the CSV export.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function rows(array $s): array
    {
        $rows = [['period', 'from', $s['from']], ['period', 'to', $s['to']]];
        foreach (['users', 'active', 'workspaces', 'invitations', 'usage', 'contact'] as $section) {
            foreach ($s[$section] as $key => $value) {
                if (is_array($value)) {
                    foreach ($value as $k => $v) {
                        $rows[] = [$section, $key.'.'.$k, (string) $v];
                    }
                } else {
                    $rows[] = [$section, $key, $value === null ? '' : (string) $value];
                }
            }
        }
        foreach (['count', 'previous', 'trend'] as $key) {
            $rows[] = ['signups', $key, $s['signups'][$key] === null ? '' : (string) $s['signups'][$key]];
        }
        foreach ($s['signups']['series']['labels'] as $i => $label) {
            $rows[] = ['signups_series', $label, (string) $s['signups']['series']['values'][$i]];
        }
        foreach ($s['adoption'] as $feature => $a) {
            $rows[] = ['adoption', $feature.'.users', (string) $a['users']];
            $rows[] = ['adoption', $feature.'.pct', $a['pct'] === null ? '' : (string) $a['pct']];
        }
        foreach (['languages', 'currencies'] as $section) {
            foreach ($s[$section] as $code => $n) {
                $rows[] = [$section, (string) $code, (string) $n];
            }
        }
        $rows[] = ['pwa', 'installs', 'not tracked'];
        foreach ($s['cohorts'] as $c) {
            $rows[] = ['cohorts', $c['month'].'.size', (string) $c['size']];
            foreach ($c['retention'] as $k => $pct) {
                $rows[] = ['cohorts', $c['month'].'.m'.$k, $pct === null ? '' : (string) $pct];
            }
        }

        return $rows;
    }

    private function activeSince(CarbonImmutable $since): int
    {
        return DB::table('user_activity_days')->where('day', '>=', $since->toDateString())->distinct()->count('user_id');
    }

    /**
     * Sign-ups per day (7 / 30 days), per week (90 days) or per month (12 months).
     *
     * @return array{labels: list<string>, values: list<int>, unit: string}
     */
    private function signupSeries(string $period, CarbonImmutable $from, CarbonImmutable $now): array
    {
        [$unit, $format, $step] = match ($period) {
            '90d' => ['week', '%x-%v', 'week'],
            '12m' => ['month', '%Y-%m', 'month'],
            default => ['day', '%Y-%m-%d', 'day'],
        };
        $counts = DB::table('users')->where('created_at', '>=', $from)
            ->select(DB::raw("DATE_FORMAT(created_at, '{$format}') as k"), DB::raw('COUNT(*) as n'))
            ->groupBy('k')->pluck('n', 'k')->all();

        $labels = [];
        $values = [];
        $cursor = $unit === 'month' ? $from->startOfMonth()->addMonth() : ($unit === 'week' ? $from->startOfWeek() : $from);
        while ($cursor->lte($now)) {
            $key = match ($unit) {
                'week' => $cursor->format('o-W'),
                'month' => $cursor->format('Y-m'),
                default => $cursor->format('Y-m-d'),
            };
            $labels[] = $key;
            $values[] = (int) ($counts[$key] ?? 0);
            $cursor = $cursor->add(1, $step);
        }

        return ['labels' => $labels, 'values' => $values, 'unit' => $unit];
    }

    /**
     * Retention by sign-up month (last 6 months): the share of each cohort
     * active in its sign-up month (m0) and in each following month.
     *
     * @return list<array{month: string, size: int, retention: list<?float>}>
     */
    private function cohorts(CarbonImmutable $now): array
    {
        $out = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = $now->startOfMonth()->subMonths($i);
            $cohort = DB::table('users')->whereBetween('created_at', [$month, $month->endOfMonth()])->select('id');
            $size = DB::query()->fromSub($cohort, 'c')->count();
            $retention = [];
            for ($k = 0; $k <= 5; $k++) {
                $m = $month->addMonths($k);
                if ($m->gt($now) || $size === 0) {
                    $retention[] = null;

                    continue;
                }
                $active = DB::table('user_activity_days')->whereIn('user_id', $cohort)
                    ->whereBetween('day', [$m->toDateString(), $m->endOfMonth()->toDateString()])->distinct()->count('user_id');
                $retention[] = $this->pct($active, $size);
            }
            $out[] = ['month' => $month->format('Y-m'), 'size' => $size, 'retention' => $retention];
        }

        return $out;
    }

    private function pct(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part * 100 / $whole, 1) : null;
    }
}
