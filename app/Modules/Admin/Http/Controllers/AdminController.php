<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Identity\Services\AccountService;
use App\Modules\Shared\Audit\AuditLog;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Shared\Audit\SecurityLogger;
use App\Modules\Shared\Support\Installed;
use App\Modules\Workspaces\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Platform administration. Manages the service, never users' finances:
 * this module must not read any financial model or table (arch-tested).
 * Every statistic is an aggregate count, never an amount.
 */
class AdminController extends Controller
{
    public function dashboard(): View
    {
        $active = SecurityEvent::query()->where('type', SecurityEvent::LOGIN_SUCCESS)
            ->where('created_at', '>=', now()->subDays(30))->distinct()->count('user_id');

        $stats = [
            'users' => User::query()->count(),
            'verified_users' => User::query()->whereNotNull('email_verified_at')->count(),
            'active_30d' => $active,
            'new_7d' => User::query()->where('created_at', '>=', now()->subDays(7))->count(),
            'suspended_users' => User::query()->whereNotNull('suspended_at')->count(),
            'workspaces' => Workspace::query()->count(),
            'shared_workspaces' => Workspace::query()->has('memberships', '>', 1)->count(),
            'failed_logins_24h' => SecurityEvent::query()->where('type', SecurityEvent::LOGIN_FAILED)->where('created_at', '>=', now()->subDay())->count(),
        ];

        $byType = Workspace::query()->select('type', DB::raw('COUNT(*) as n'))->groupBy('type')->pluck('n', 'type')->all();

        // Sign-ups per month, last 12 months (counts only).
        $from = CarbonImmutable::now()->startOfMonth()->subMonths(11);
        $rows = User::query()->where('created_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as ym, COUNT(*) as n")->groupBy('ym')->pluck('n', 'ym')->all();
        $labels = [];
        $values = [];
        for ($m = $from; $m->lte(now()); $m = $m->addMonth()) {
            $labels[] = $m->locale(app()->getLocale())->translatedFormat('M Y');
            $values[] = (int) ($rows[$m->format('Y-m')] ?? 0);
        }

        return view('admin.dashboard', [
            'stats' => $stats,
            'byType' => $byType,
            'chart' => ['type' => 'bar', 'legend' => false, 'labels' => $labels, 'datasets' => [['label' => __('admin.stats.signups'), 'data' => $values, 'color' => 'actual']]],
        ]);
    }

    public function users(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $status = (string) $request->query('status', '');

        $users = User::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('email', 'like', '%'.addcslashes($search, '%_').'%')
                ->orWhere('name', 'like', '%'.addcslashes($search, '%_').'%')))
            ->when($status === 'suspended', fn ($q) => $q->whereNotNull('suspended_at'))
            ->when($status === 'unverified', fn ($q) => $q->whereNull('email_verified_at'))
            ->when($status === 'admin', fn ($q) => $q->where('platform_role', User::ROLE_PLATFORM_ADMIN))
            ->when($status === 'deleting' && Installed::accountRestore(), fn ($q) => $q->whereNotNull('deletion_requested_at'))
            ->where('email', 'not like', User::ERASED_PREFIX.'%')
            ->withCount('workspaces')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users', compact('users', 'search', 'status'));
    }

    /**
     * Account metadata only: no workspace content, no amounts.
     */
    public function showUser(User $user): View
    {
        return view('admin.user', [
            'user' => $user->loadCount('workspaces'),
            'lastLogin' => SecurityEvent::query()->where('user_id', $user->id)->where('type', SecurityEvent::LOGIN_SUCCESS)->latest('id')->value('created_at'),
            'events' => SecurityEvent::query()->where('user_id', $user->id)->latest('id')->limit(10)->get(),
            'adminCount' => User::query()->where('platform_role', User::ROLE_PLATFORM_ADMIN)->count(),
        ]);
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422);

        $user->forceFill(['suspended_at' => now()])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        SecurityLogger::event(SecurityEvent::SUSPENDED, $user->id);
        SecurityLogger::audit('admin.user.suspended', $user, ['suspended_at'], null);

        return back()->with('toast', __('admin.user_suspended'));
    }

    public function activate(User $user): RedirectResponse
    {
        $user->forceFill(['suspended_at' => null])->save();
        SecurityLogger::event(SecurityEvent::ACTIVATED, $user->id);
        SecurityLogger::audit('admin.user.activated', $user, ['suspended_at'], null);

        return back()->with('toast', __('admin.user_activated'));
    }

    public function resendVerification(User $user): RedirectResponse
    {
        if (! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
            SecurityLogger::audit('admin.user.verification_resent', $user, [], null);
        }

        return back()->with('toast', __('admin.verification_resent'));
    }

    /**
     * The current password stops working, sessions are closed and a reset
     * link is emailed to the user.
     */
    public function forceReset(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422);

        $user->forceFill(['password' => Hash::make(Str::random(64)), 'remember_token' => Str::random(60)])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        Password::broker()->sendResetLink(['email' => $user->email]);
        SecurityLogger::audit('admin.user.password_reset_forced', $user, ['password'], null);

        return back()->with('toast', __('admin.reset_forced'));
    }

    public function promote(User $user): RedirectResponse
    {
        $user->forceFill(['platform_role' => User::ROLE_PLATFORM_ADMIN])->save();
        SecurityLogger::audit('admin.user.promoted', $user, ['platform_role'], null);

        return back()->with('toast', __('admin.promoted'));
    }

    public function demote(User $user): RedirectResponse
    {
        $admins = User::query()->where('platform_role', User::ROLE_PLATFORM_ADMIN)->count();
        if ($admins <= 1) {
            return back()->withErrors(['user' => __('admin.errors.last_admin')]);
        }
        $user->forceFill(['platform_role' => null])->save();
        SecurityLogger::audit('admin.user.demoted', $user, ['platform_role'], null);

        return back()->with('toast', __('admin.demoted'));
    }

    public function destroyUser(Request $request, User $user, AccountService $accounts): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422);
        $request->validate(['confirm_email' => ['required', 'in:'.$user->email]]);

        if ($user->isPlatformAdmin() && User::query()->where('platform_role', User::ROLE_PLATFORM_ADMIN)->count() <= 1) {
            return back()->withErrors(['user' => __('admin.errors.last_admin')]);
        }
        $blocking = $accounts->blockingWorkspaces($user);
        if ($blocking->isNotEmpty()) {
            return back()->withErrors(['user' => __('admin.errors.owns_shared', ['count' => $blocking->count()])]);
        }

        SecurityLogger::audit('admin.user.deleted', null, ['user'], null);
        $accounts->delete($user);

        return redirect()->route('admin.users')->with('toast', __('admin.user_deleted'));
    }

    /** A new address must be confirmed again by its owner. */
    public function updateUser(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422);
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
        ]);
        $newAddress = $data['email'] !== $user->email;
        $user->forceFill($data + ($newAddress ? ['email_verified_at' => null] : []))->save();
        if ($newAddress) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
            $user->sendEmailVerificationNotification();
        }
        SecurityLogger::audit('admin.user.updated', $user, array_keys($data), null);

        return back()->with('toast', __('common.saved'));
    }

    public function closeSessions(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422);
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->save();
        SecurityLogger::audit('admin.user.sessions_closed', $user, ['sessions'], null);

        return back()->with('toast', __('admin.sessions_closed'));
    }

    /** Lost phone: the password alone opens the account until 2FA is set again. */
    public function removeTwoFactor(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422);
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        SecurityLogger::audit('admin.user.two_factor_removed', $user, ['two_factor'], null);

        return back()->with('toast', __('admin.two_factor_removed'));
    }

    /** A person who cannot reach their email asks support to restore their account. */
    public function restoreUser(User $user, AccountService $accounts): RedirectResponse
    {
        if (! $accounts->restore($user)) {
            return back()->withErrors(['user' => __('account.restore.nothing')]);
        }
        SecurityLogger::audit('admin.user.restored', $user, ['deletion_requested_at'], null);

        return back()->with('toast', __('admin.user_restored'));
    }

    public function workspaces(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        // Metadata only: name, type, member count, dates. No amounts.
        $workspaces = Workspace::query()
            ->select(['id', 'public_id', 'name', 'type', 'created_at'])
            ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_').'%'))
            ->withCount('memberships')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.workspaces', compact('workspaces', 'search'));
    }

    public function securityEvents(Request $request): View
    {
        $type = (string) $request->query('type', '');
        $events = SecurityEvent::query()->with('user:id,email')
            ->when($type !== '', fn ($q) => $q->where('type', $type))->latest('id')->paginate(50)->withQueryString();
        $types = array_keys((array) trans('admin.events'));

        return view('admin.security', compact('events', 'type', 'types'));
    }

    /**
     * What admins changed (setting keys, account actions) — never values.
     */
    public function audit(): View
    {
        $logs = AuditLog::query()->with('user:id,name,email')->where('action', 'like', 'admin.%')->latest('id')->paginate(50);

        return view('admin.audit', compact('logs'));
    }
}
