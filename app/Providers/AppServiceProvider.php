<?php

namespace App\Providers;

use App\Modules\Household\Services\MemberPeriods;
use App\Modules\Household\Services\SettlementGuard;
use App\Modules\Identity\Models\User;
use App\Modules\Insights\Statistics\FeatureUsageCounts;
use App\Modules\Ledger\Livewire\QuickAdd;
use App\Modules\Ledger\Models\Transaction;
use App\Modules\Planning\Models\PlanEntry;
use App\Modules\Planning\Services\AllowanceService;
use App\Modules\Planning\Services\DefaultCategories;
use App\Modules\Platform\Contracts\UsageCounts;
use App\Modules\Scenarios\Livewire\ScenarioBuilder;
use App\Modules\Shared\Audit\SecurityEvent;
use App\Modules\Shared\Audit\SecurityLogger;
use App\Modules\Shared\Tenancy\CurrentWorkspace;
use App\Modules\Shared\Tenancy\RoleCache;
use App\Modules\Workspaces\Events\WorkspaceCreated;
use App\Modules\Workspaces\Models\Workspace;
use App\Modules\Workspaces\Models\WorkspaceMember;
use App\Modules\Workspaces\Services\WorkspaceService;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RoleCache::class);
        $this->app->scoped(CurrentWorkspace::class);
        // Admin statistics receive feature usage as plain counts only.
        $this->app->bind(UsageCounts::class, FeatureUsageCounts::class);
    }

    public function boot(): void
    {
        WorkspaceMember::created(fn (WorkspaceMember $m) => app(MemberPeriods::class)->joined($m));
        WorkspaceMember::deleted(fn (WorkspaceMember $m) => app(MemberPeriods::class)->left($m->workspace_id, $m->user_id));

        // Behind a hosting proxy, generate https:// links when the site is HTTPS.
        if ($this->app->environment('production') && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        foreach (ModulePolicies::map() as $model => $policy) {
            Gate::policy($model, $policy);
        }

        Gate::define('platform-admin', fn (User $user) => $user->isPlatformAdmin() && ! $user->isSuspended());

        // Security events (hashed IP / user agent, no request data).
        Event::listen(Login::class, fn (Login $e) => SecurityLogger::event(SecurityEvent::LOGIN_SUCCESS, $e->user->getAuthIdentifier()));
        Event::listen(Failed::class, fn (Failed $e) => SecurityLogger::event(SecurityEvent::LOGIN_FAILED, $e->user?->getAuthIdentifier()));
        Event::listen(Lockout::class, fn () => SecurityLogger::event(SecurityEvent::LOCKOUT));
        Event::listen(Logout::class, fn (Logout $e) => SecurityLogger::event(SecurityEvent::LOGOUT, $e->user?->getAuthIdentifier()));
        Event::listen(TwoFactorAuthenticationConfirmed::class, fn ($e) => SecurityLogger::event(SecurityEvent::TWO_FACTOR_ENABLED, $e->user->id));
        Event::listen(TwoFactorAuthenticationDisabled::class, fn ($e) => SecurityLogger::event(SecurityEvent::TWO_FACTOR_DISABLED, $e->user->id));

        Event::listen(WorkspaceCreated::class, [DefaultCategories::class, 'handle']);

        // Household allowance ↔ personal income synchronisation.
        $allowance = fn () => app(AllowanceService::class);
        PlanEntry::saved(fn ($e) => $allowance()->entrySaved($e));
        PlanEntry::deleted(fn ($e) => $allowance()->entryDeleted($e));
        Transaction::saved(fn ($t) => $allowance()->transactionSaved($t));
        Transaction::deleted(fn ($t) => $allowance()->transactionDeleted($t));
        Transaction::restored(fn ($t) => $allowance()->transactionRestored($t));

        // Month-end settlement: default payer, closed months locked.
        Transaction::creating(fn ($t) => SettlementGuard::creating($t));
        Transaction::saving(fn ($t) => SettlementGuard::saving($t));
        Transaction::deleting(fn ($t) => SettlementGuard::deleting($t));
        Transaction::restoring(fn ($t) => SettlementGuard::restoring($t));

        Livewire::component('quick-add', QuickAdd::class);
        Livewire::component('scenario-builder', ScenarioBuilder::class);

        // A personal workspace is created as soon as the email is verified.
        Event::listen(Verified::class, function (Verified $e) {
            if ($e->user instanceof User && ! $e->user->isPlatformAdmin()) {
                app(WorkspaceService::class)->ensurePersonalWorkspace($e->user);
            }
        });
    }
}
