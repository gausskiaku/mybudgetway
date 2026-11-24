<?php

use App\Modules\Insights\Http\Controllers\DashboardController;
use App\Modules\Insights\Http\Controllers\OnboardingController;
use App\Modules\Insights\Http\Controllers\SectionController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'show'])->name('dashboard');
Route::get('/welcome', [OnboardingController::class, 'show'])->name('onboarding');
Route::post('/welcome', [OnboardingController::class, 'store'])->name('onboarding.store');
Route::get('/goals', [SectionController::class, 'goals'])->name('goals');
Route::get('/reports', [SectionController::class, 'reports'])->name('reports');
Route::get('/what-if', [SectionController::class, 'whatIf'])->name('whatif');
Route::get('/more', [SectionController::class, 'more'])->name('more');
