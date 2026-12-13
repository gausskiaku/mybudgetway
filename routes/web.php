<?php

use App\Modules\Admin\Http\Controllers\AdminController;
use App\Modules\Admin\Http\Controllers\AnnouncementController;
use App\Modules\Admin\Http\Controllers\ErrorController;
use App\Modules\Admin\Http\Controllers\MessageController;
use App\Modules\Admin\Http\Controllers\SettingsController as AdminSettingsController;
use App\Modules\Admin\Http\Controllers\StatisticsController;
use App\Modules\Admin\Http\Controllers\SystemController;
use App\Modules\Admin\Http\Controllers\TextController;
use App\Modules\Identity\Http\Controllers\AccountController;
use App\Modules\Identity\Http\Controllers\GoogleAuthController;
use App\Modules\Identity\Http\Controllers\LocaleController;
use App\Modules\Identity\Http\Controllers\RestoreAccountController;
use App\Modules\Identity\Http\Controllers\SettingsController;
use App\Modules\Planning\Http\Controllers\AllowanceRequestController;
use App\Modules\Platform\Http\Controllers\ClientErrorController;
use App\Modules\Platform\Http\Controllers\ContactController;
use App\Modules\Platform\Http\Controllers\GuideController;
use App\Modules\Platform\Http\Controllers\InstallController;
use App\Modules\Platform\Http\Controllers\PlatformController;
use App\Modules\Workspaces\Http\Controllers\InvitationController;
use App\Modules\Workspaces\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check() ? redirect()->route('app') : view('landing');
})->name('home');

Route::get('/privacy', fn () => view('legal', ['page' => 'privacy']))->name('privacy');
Route::get('/terms', fn () => view('legal', ['page' => 'terms']))->name('terms');

// The user guide (public: useful before signing up too).
Route::get('/guide', [GuideController::class, 'index'])->name('guide');
Route::get('/guide/{topic}', [GuideController::class, 'show'])->where('topic', '[a-z-]+')->name('guide.show');

Route::post('/locale/{locale}', LocaleController::class)->name('locale.switch');

Route::get('/offline', fn () => view('offline'))->name('offline');

// For search engines: every public page, in each language (hreflang).
Route::get('/sitemap.xml', function (\App\Modules\Platform\Guide $guide) {
    $pages = [route('home'), route('guide'), route('privacy'), route('terms')];
    foreach (collect($guide->groups())->collapse()->keys() as $topic) {
        $pages[] = route('guide.show', $topic);
    }

    return response()->view('sitemap', ['pages' => $pages], 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->name('sitemap');

// PWA manifest, localized (name, description, language), with the brand.
Route::get('/manifest.webmanifest', function () {
    $icons = settings()->has('brand.icon') ? [
        ['src' => route('brand.asset', 'icon-192', false), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => route('brand.asset', 'icon-512', false), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => route('brand.asset', 'maskable', false), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
    ] : [
        ['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/icons/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ['src' => '/icons/maskable-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'],
        ['src' => '/icons/icon.svg', 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'],
    ];

    return response()->json([
        'name' => brand_name(),
        'short_name' => mb_substr(brand_name(), 0, 12),
        'description' => brand_tagline(),
        'lang' => app()->getLocale(),
        'id' => '/app',
        'start_url' => '/app',
        'scope' => '/',
        'display' => 'standalone',
        'orientation' => 'portrait',
        'background_color' => '#171512',
        'theme_color' => '#171512',
        'categories' => ['finance', 'productivity'],
        'icons' => $icons,
    ], 200, ['Content-Type' => 'application/manifest+json']);
})->name('manifest');

// One-time installer (INSTALL_TOKEN in .env; disabled after use).
Route::middleware('throttle:installer')->prefix('install/{token}')->where(['token' => '[A-Za-z0-9]{32,128}'])->group(function () {
    Route::get('/', [InstallController::class, 'show'])->name('install');
    Route::post('/migrate', [InstallController::class, 'migrate'])->name('install.migrate');
    Route::post('/admin', [InstallController::class, 'admin'])->name('install.admin');
});

// Errors seen by the browser (scripts, network, files).
Route::post('/client-errors', ClientErrorController::class)->middleware('throttle:20,1')->name('client-errors');

// Public contact form of the home page.
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');

// Brand images uploaded by the admin, maintenance bypass link.
Route::get('/brand/{name}', [PlatformController::class, 'asset'])->where('name', '[a-z0-9-]+')->name('brand.asset');
Route::get('/maintenance/bypass/{secret}', [PlatformController::class, 'bypass'])
    ->middleware('throttle:maintenance-bypass')->where('secret', '[A-Za-z0-9]{16,64}')->name('maintenance.bypass');

// A deleted account can be restored for 30 days.
Route::middleware('throttle:6,1')->group(function () {
    Route::get('/account/restore/{user}', [RestoreAccountController::class, 'link'])->middleware('signed')->where('user', '[0-9A-Za-z]{26}')->name('account.restore.link');
    Route::get('/account/restore', [RestoreAccountController::class, 'show'])->name('account.restore');
    Route::post('/account/restore', [RestoreAccountController::class, 'restore'])->name('account.restore.store');
});

// "Continue with Google" (sign in or sign up).
Route::middleware(['guest', 'throttle:10,1'])->prefix('auth/google')->name('auth.google')->group(function () {
    Route::get('/', [GoogleAuthController::class, 'redirect']);
    Route::get('/callback', [GoogleAuthController::class, 'callback'])->name('.callback');
});

// Invitation landing page (guests are asked to log in or register first).
Route::get('/invitations/{token}', [InvitationController::class, 'show'])
    ->middleware('throttle:invitation-view')
    ->where('token', '[A-Za-z0-9]{64}')
    ->name('invitations.show');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/app', [WorkspaceController::class, 'enter'])->name('app');
    Route::post('/announcements/{announcement}/dismiss', [PlatformController::class, 'dismiss'])->name('announcements.dismiss');

    // Allowance links that concern me (consent: only I can accept them).
    Route::middleware('feature:allowance')->prefix('allowance-requests')->group(function () {
        Route::get('/', [AllowanceRequestController::class, 'index'])->name('allowance-requests');
        Route::post('/{link}/accept', [AllowanceRequestController::class, 'accept'])->where('link', '[0-9A-Za-z]{26}')->name('allowance-requests.accept');
        Route::post('/{link}/decline', [AllowanceRequestController::class, 'decline'])->where('link', '[0-9A-Za-z]{26}')->name('allowance-requests.decline');
        Route::put('/{link}/rate', [AllowanceRequestController::class, 'rate'])->where('link', '[0-9A-Za-z]{26}')->name('allowance-requests.rate');
        Route::delete('/{link}', [AllowanceRequestController::class, 'unlink'])->where('link', '[0-9A-Za-z]{26}')->name('allowance-requests.unlink');
    });

    Route::post('/invitations/{token}/accept', [InvitationController::class, 'accept'])
        ->middleware('throttle:invitation-accept')
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('invitations.accept');

    Route::post('/my-invitations/{invitation}', [InvitationController::class, 'acceptMine'])->middleware('throttle:invitation-accept')->where('invitation', '[0-9A-Za-z]{26}')->name('invitations.accept-mine');

    Route::get('/settings', [SettingsController::class, 'show'])->name('settings');
    // Help & contact (short FAQ + the contact form, prefilled).
    Route::get('/help', [ContactController::class, 'help'])->name('help');
    Route::put('/settings/preferences', [SettingsController::class, 'updatePreferences'])->name('settings.preferences');
    Route::post('/settings/theme', [SettingsController::class, 'toggleTheme'])->name('settings.theme');
    Route::get('/settings/export', [AccountController::class, 'export'])->middleware('throttle:account-export')->name('account.export');
    Route::delete('/settings/account', [AccountController::class, 'destroy'])->middleware('throttle:account-delete')->name('account.destroy');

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
Route::prefix(config('app.admin_path'))
    ->middleware(['auth', 'verified', 'platform.admin'])
    ->name('admin.')
    ->group(function () {
        Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/users', [AdminController::class, 'users'])->name('users');
        Route::get('/users/{user}', [AdminController::class, 'showUser'])->name('users.show');
        Route::post('/users/{user}/suspend', [AdminController::class, 'suspend'])->name('users.suspend');
        Route::put('/users/{user}', [AdminController::class, 'updateUser'])->name('users.update');
        Route::post('/users/{user}/sessions', [AdminController::class, 'closeSessions'])->name('users.sessions');
        Route::post('/users/{user}/two-factor', [AdminController::class, 'removeTwoFactor'])->name('users.two-factor');
        Route::post('/users/{user}/restore', [AdminController::class, 'restoreUser'])->name('users.restore');
        Route::post('/users/{user}/activate', [AdminController::class, 'activate'])->name('users.activate');
        Route::post('/users/{user}/verification', [AdminController::class, 'resendVerification'])->middleware('throttle:admin-user-mail')->name('users.verification');
        Route::post('/users/{user}/reset', [AdminController::class, 'forceReset'])->middleware('throttle:admin-user-reset')->name('users.reset');
        Route::post('/users/{user}/promote', [AdminController::class, 'promote'])->name('users.promote');
        Route::post('/users/{user}/demote', [AdminController::class, 'demote'])->name('users.demote');
        Route::delete('/users/{user}', [AdminController::class, 'destroyUser'])->name('users.destroy');
        Route::get('/workspaces', [AdminController::class, 'workspaces'])->name('workspaces');
        Route::get('/statistics', [StatisticsController::class, 'show'])->name('statistics');
        Route::get('/statistics/export', [StatisticsController::class, 'csv'])->middleware('throttle:report-export')->name('statistics.csv');
        Route::get('/audit', [AdminController::class, 'audit'])->name('audit');

        Route::get('/texts', [TextController::class, 'index'])->name('texts');
        Route::put('/texts', [TextController::class, 'update'])->name('texts.update');
        Route::get('/settings', [AdminSettingsController::class, 'index'])->name('settings');
        Route::post('/settings/assets', [AdminSettingsController::class, 'upload'])->middleware('throttle:admin-upload')->name('settings.upload');
        Route::delete('/settings/assets/{kind}', [AdminSettingsController::class, 'removeAsset'])->name('settings.asset.remove');
        Route::post('/settings/mail/test', [AdminSettingsController::class, 'testMail'])->middleware('throttle:admin-mail-test')->name('settings.mail.test');
        Route::get('/settings/{section}', [AdminSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('/settings/{section}', [AdminSettingsController::class, 'update'])->name('settings.update');

        Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements');
        Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
        Route::post('/announcements/{announcement}/toggle', [AnnouncementController::class, 'toggle'])->name('announcements.toggle');
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');

        Route::get('/messages', [MessageController::class, 'index'])->name('messages');
        Route::get('/errors', [ErrorController::class, 'index'])->name('errors');
        Route::post('/errors/{error}/resolve', [ErrorController::class, 'resolve'])->name('errors.resolve');
        Route::post('/messages/{message}/reply', [MessageController::class, 'reply'])->middleware('throttle:admin-user-mail')->name('messages.reply');
        Route::post('/messages/{message}/handle', [MessageController::class, 'handle'])->name('messages.handle');
        Route::delete('/messages/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');
        Route::post('/messages/{message}/retry', [MessageController::class, 'retry'])->middleware('throttle:admin-mail-test')->name('messages.retry');
        Route::get('/system', [SystemController::class, 'show'])->name('system');
        Route::get('/versions', [SystemController::class, 'versions'])->name('versions');
        Route::post('/system/caches', [SystemController::class, 'clearCaches'])->name('system.caches');
        Route::post('/system/rates', [SystemController::class, 'refreshRates'])->middleware('throttle:admin-rates')->name('system.rates');
        Route::post('/system/backup', [SystemController::class, 'backup'])->middleware('throttle:admin-backup')->name('system.backup');
        Route::get('/security', [AdminController::class, 'securityEvents'])->name('security');
    });

// Component gallery, local environment only.
if (app()->environment('local', 'testing')) {
    Route::get('/dev/components', fn () => view('dev.components'))->name('dev.components');
}
