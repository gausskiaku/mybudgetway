<?php

use App\Modules\Admin\Http\Controllers\AdminController;
use App\Modules\Identity\Http\Controllers\AccountController;
use App\Modules\Identity\Http\Controllers\LocaleController;
use App\Modules\Identity\Http\Controllers\SettingsController;
use App\Modules\Workspaces\Http\Controllers\InvitationController;
use App\Modules\Workspaces\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('app') : view('landing');
})->name('home');

Route::get('/privacy', fn () => view('legal', ['page' => 'privacy']))->name('privacy');
Route::get('/terms', fn () => view('legal', ['page' => 'terms']))->name('terms');

Route::post('/locale/{locale}', LocaleController::class)->name('locale.switch');

Route::get('/offline', fn () => view('offline'))->name('offline');

// PWA manifest, localized (name, description, language).
Route::get('/manifest.webmanifest', function () {
    return response()->json([
        'name' => 'MyBudgetWay',
        'short_name' => 'MyBudgetWay',
        'description' => __('common.tagline'),
        'lang' => app()->getLocale(),
        'id' => '/app',
        'start_url' => '/app',
        'scope' => '/',
        'display' => 'standalone',
        'orientation' => 'portrait',
        'background_color' => '#0B0D0F',
        'theme_color' => '#0B0D0F',
        'categories' => ['finance', 'productivity'],
        'icons' => [
            ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => '/icons/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
            ['src' => '/icons/icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json']);
})->name('manifest');

// Invitation landing page (guests are asked to log in or register first).
Route::get('/invitations/{token}', [InvitationController::class, 'show'])
    ->middleware('throttle:30,1')
    ->where('token', '[A-Za-z0-9]{64}')
    ->name('invitations.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/app', [WorkspaceController::class, 'enter'])->name('app');

    Route::post('/invitations/{token}/accept', [InvitationController::class, 'accept'])
        ->middleware('throttle:10,1')
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('invitations.accept');

    Route::get('/settings', [SettingsController::class, 'show'])->name('settings');
    Route::put('/settings/preferences', [SettingsController::class, 'updatePreferences'])->name('settings.preferences');
    Route::post('/settings/theme', [SettingsController::class, 'toggleTheme'])->name('settings.theme');
    Route::get('/settings/export', [AccountController::class, 'export'])->middleware('throttle:5,1')->name('account.export');
    Route::delete('/settings/account', [AccountController::class, 'destroy'])->middleware('throttle:5,1')->name('account.destroy');

    Route::get('/workspaces/create', [WorkspaceController::class, 'create'])->name('workspaces.create');
    Route::post('/workspaces', [WorkspaceController::class, 'store'])->name('workspaces.store');

    // Everything inside a workspace. Membership is checked by middleware,
    // child records are resolved through the workspace (scoped bindings).
    Route::prefix('w/{workspace}')
        ->middleware('workspace.member')
        ->scopeBindings()
        ->name('workspace.')
        ->group(base_path('routes/workspace.php'));
});

// Platform administration: its own route group and middleware.
Route::prefix('admin')
    ->middleware(['auth', 'verified', 'platform.admin'])
    ->name('admin.')
    ->group(function () {
        Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/users', [AdminController::class, 'users'])->name('users');
        Route::post('/users/{user}/suspend', [AdminController::class, 'suspend'])->name('users.suspend');
        Route::post('/users/{user}/activate', [AdminController::class, 'activate'])->name('users.activate');
        Route::get('/workspaces', [AdminController::class, 'workspaces'])->name('workspaces');
        Route::get('/security', [AdminController::class, 'securityEvents'])->name('security');
    });

// Component gallery, local environment only.
if (app()->environment('local', 'testing')) {
    Route::get('/dev/components', fn () => view('dev.components'))->name('dev.components');
}
