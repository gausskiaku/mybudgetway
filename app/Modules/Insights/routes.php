<?php

use App\Modules\Insights\Http\Controllers\SectionController;
use Illuminate\Support\Facades\Route;

Route::get('/', [SectionController::class, 'dashboard'])->name('dashboard');
Route::get('/planning', [SectionController::class, 'planning'])->name('planning');
Route::get('/transactions', [SectionController::class, 'transactions'])->name('transactions');
Route::get('/goals', [SectionController::class, 'goals'])->name('goals');
Route::get('/reports', [SectionController::class, 'reports'])->name('reports');
Route::get('/what-if', [SectionController::class, 'whatIf'])->name('whatif');
Route::get('/more', [SectionController::class, 'more'])->name('more');
