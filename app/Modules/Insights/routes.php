<?php

use App\Modules\Insights\Http\Controllers\DashboardController;
use App\Modules\Insights\Http\Controllers\OnboardingController;
use App\Modules\Insights\Http\Controllers\ReportController;
use App\Modules\Insights\Http\Controllers\SectionController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'show'])->name('dashboard');
Route::get('/welcome', [OnboardingController::class, 'show'])->name('onboarding');
Route::post('/welcome', [OnboardingController::class, 'store'])->name('onboarding.store');
Route::get('/reports', [ReportController::class, 'show'])->name('reports');
Route::get('/reports/export/{format}', [ReportController::class, 'export'])->middleware(['throttle:report-export', 'feature:exports'])->name('reports.export');
Route::get('/reports/month/{month}', [ReportController::class, 'monthRecap'])->middleware(['throttle:report-export', 'feature:exports'])->name('reports.month-recap');
Route::get('/more', [SectionController::class, 'more'])->name('more');
