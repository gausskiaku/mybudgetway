<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\User;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Shared\Audit\SecurityLogger;
use App\Modules\Workspaces\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Platform administration. Manages the service, never users' finances:
 * this module must not read any financial model or table (arch-tested).
 */
class AdminController extends Controller
{
    public function dashboard(): View
    {
        $stats = [
            'users' => User::query()->count(),
            'verified_users' => User::query()->whereNotNull('email_verified_at')->count(),
            'suspended_users' => User::query()->whereNotNull('suspended_at')->count(),
            'workspaces' => Workspace::query()->count(),
            'shared_workspaces' => Workspace::query()->has('memberships', '>', 1)->count(),
            'security_events_24h' => SecurityEvent::query()->where('created_at', '>=', now()->subDay())->count(),
            'failed_logins_24h' => SecurityEvent::query()->where('type', SecurityEvent::LOGIN_FAILED)
                ->where('created_at', '>=', now()->subDay())->count(),
        ];

        $health = [
            'database' => $this->databaseOk(),
            'pending_jobs' => DB::table('jobs')->count(),
            'failed_jobs' => DB::table('failed_jobs')->count(),
            'storage_mb' => round($this->directorySize(storage_path('app')) / 1048576, 2),
            'log_mb' => round($this->directorySize(storage_path('logs')) / 1048576, 2),
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
        ];

        return view('admin.dashboard', compact('stats', 'health'));
    }

    public function users(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $users = User::query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('email', 'like', '%'.addcslashes($search, '%_').'%')
                ->orWhere('name', 'like', '%'.addcslashes($search, '%_').'%')))
            ->withCount('workspaces')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.users', compact('users', 'search'));
    }

    public function suspend(Request $request, User $user): RedirectResponse
    {
        abort_if($user->id === $request->user()->id, 422);

        $user->forceFill(['suspended_at' => now()])->save();
        DB::table('sessions')->where('user_id', $user->id)->delete();
        SecurityLogger::event(SecurityEvent::SUSPENDED, $user->id);

        return back()->with('toast', __('admin.user_suspended'));
    }

    public function activate(User $user): RedirectResponse
    {
        $user->forceFill(['suspended_at' => null])->save();
        SecurityLogger::event(SecurityEvent::ACTIVATED, $user->id);

        return back()->with('toast', __('admin.user_activated'));
    }

    public function workspaces(): View
    {
        // Metadata only: name, type, member count, dates. No amounts.
        $workspaces = Workspace::query()
            ->select(['id', 'public_id', 'name', 'type', 'created_at'])
            ->withCount('memberships')
            ->orderByDesc('id')
            ->paginate(25);

        return view('admin.workspaces', compact('workspaces'));
    }

    public function securityEvents(): View
    {
        $events = SecurityEvent::query()->with('user:id,email')->latest('id')->paginate(50);

        return view('admin.security', compact('events'));
    }

    private function databaseOk(): bool
    {
        try {
            DB::select('select 1');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    private function directorySize(string $path): int
    {
        if (! is_dir($path)) {
            return 0;
        }
        $size = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $size += $file->getSize();
        }

        return $size;
    }
}
