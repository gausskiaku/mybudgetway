<?php

namespace App\Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\DatabaseBackup;
use App\Modules\Platform\ExchangeRates;
use App\Modules\Platform\Settings;
use App\Modules\Platform\SiteBackup;
use App\Modules\Platform\Versions;
use App\Modules\Shared\Audit\AuditLog;
use App\Modules\Shared\Audit\SecurityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SystemController extends Controller
{
    public function show(): View
    {
        $free = @disk_free_space(storage_path());
        $total = @disk_total_space(storage_path());

        return view('admin.system', [
            'cronLine' => $this->cronLine(),
            'health' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'database' => $this->databaseOk(),
                'pending_jobs' => DB::table('jobs')->count(),
                'failed_jobs' => DB::table('failed_jobs')->count(),
                'scheduler' => Cache::get('scheduler.last_run'),
                'disk_free_gb' => $free ? round($free / 1073741824, 1) : null,
                'disk_total_gb' => $total ? round($total / 1073741824, 1) : null,
                'mailer' => config('mail.default'),
                'environment' => app()->environment(),
                'last_backup' => AuditLog::query()->whereIn('action', ['admin.system.backup_downloaded', 'admin.system.site_backup_downloaded'])->max('created_at'),
                'debug' => (bool) config('app.debug'),
                'rates' => settings('features.exchange_rates') ? (settings('rates.last_update') ?: null) : false,
            ],
        ]);
    }

    public function versions(Versions $versions): View
    {
        return view('admin.versions', [
            'releases' => $versions->news(),
            'current' => $versions->current(),
            'commit' => $versions->commit(),
            'repository' => $versions->repository(),
            'deployments' => $versions->deployments(),
            'pending' => $versions->pendingMigrations(),
        ]);
    }

    public function clearCaches(Settings $settings): RedirectResponse
    {
        $lastRun = Cache::get('scheduler.last_run');
        Artisan::call('cache:clear');
        if ($lastRun) {
            Cache::forever('scheduler.last_run', $lastRun);
        }
        Artisan::call('view:clear');
        $settings->flush();
        SecurityLogger::audit('admin.system.caches_cleared', null, [], null);

        return back()->with('toast', __('admin_settings.caches_cleared'));
    }

    public function refreshRates(ExchangeRates $rates): RedirectResponse
    {
        $count = $rates->refresh();
        SecurityLogger::audit('admin.system.rates_refreshed', null, [], null);

        return back()->with('toast', $count > 0 ? __('admin_settings.system.rates_ok', ['count' => $count]) : __('admin_settings.system.rates_failed'));
    }

    /**
     * Encrypted database backup. Only for admins with two-step verification.
     */
    public function backup(Request $request, DatabaseBackup $backup, SiteBackup $site): BinaryFileResponse|RedirectResponse
    {
        if (! $request->user()->two_factor_confirmed_at) {
            return back()->withErrors(['backup' => __('admin_settings.errors.backup_2fa')]);
        }
        $data = $request->validate([
            'password' => ['required', 'string', 'current_password:web'],
            'contents' => ['nullable', 'in:site,database'],
            'archive_password' => ['required', 'string', 'min:12', 'max:128', 'confirmed'],
        ]);

        $full = ($data['contents'] ?? 'database') === 'site';
        try {
            $file = $full ? $site->create($data['archive_password']) : $backup->create($data['archive_password']);
        } catch (\Throwable $e) {
            report($e);

            return back()->withErrors(['backup' => __('admin_settings.errors.backup_failed')]);
        }
        SecurityLogger::audit($full ? 'admin.system.site_backup_downloaded' : 'admin.system.backup_downloaded', null, [], null);

        return response()->download($file)->deleteFileAfterSend(true);
    }

    /** The line to paste in cPanel, with the real folder of the site and the PHP version it uses. */
    private function cronLine(): string
    {
        $php = PHP_BINDIR.'/php';

        return 'cd '.base_path().' && '.(@is_executable($php) ? $php : 'php').' artisan schedule:run >> /dev/null 2>&1';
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
}
