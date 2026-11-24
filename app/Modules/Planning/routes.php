<?php

use App\Modules\Planning\Http\Controllers\AllowanceController;
use App\Modules\Planning\Http\Controllers\CategoryController;
use App\Modules\Planning\Http\Controllers\ImportController;
use App\Modules\Planning\Http\Controllers\IncomeSourceController;
use App\Modules\Planning\Http\Controllers\PlanningController;
use App\Modules\Planning\Http\Controllers\RecurringRuleController;
use Illuminate\Support\Facades\Route;

Route::get('/planning', [PlanningController::class, 'index'])->name('planning');
Route::put('/planning/line', [PlanningController::class, 'updateLine'])->name('planning.line');
Route::put('/planning/annual', [PlanningController::class, 'updateAnnual'])->name('planning.annual');
Route::post('/planning/copy-month', [PlanningController::class, 'copyMonth'])->name('planning.copy-month');
Route::post('/planning/copy-year', [PlanningController::class, 'copyYear'])->name('planning.copy-year');
Route::post('/planning/close', [PlanningController::class, 'close'])->name('planning.close');
Route::delete('/planning/close', [PlanningController::class, 'reopen'])->name('planning.reopen');
Route::post('/planning/adjustments', [PlanningController::class, 'storeAdjustment'])->name('planning.adjustments.store');
Route::delete('/planning/adjustments/{adjustment}', [PlanningController::class, 'destroyAdjustment'])->name('planning.adjustments.destroy');
Route::get('/planning/history', [PlanningController::class, 'history'])->name('planning.history');

Route::get('/categories', [CategoryController::class, 'index'])->name('categories');
Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
Route::post('/categories/{category}/archive', [CategoryController::class, 'archive'])->name('categories.archive');
Route::post('/categories/{category}/restore', [CategoryController::class, 'restore'])->name('categories.restore');

Route::get('/import', [ImportController::class, 'index'])->name('import');
Route::post('/import', [ImportController::class, 'store'])->middleware('throttle:10,1')->name('import.store');
Route::get('/import/template', [ImportController::class, 'template'])->name('import.template');
Route::get('/import/{batch}', [ImportController::class, 'show'])->name('import.show');
Route::post('/import/{batch}/confirm', [ImportController::class, 'confirm'])->name('import.confirm');
Route::post('/import/{batch}/undo', [ImportController::class, 'undo'])->name('import.undo');
Route::delete('/import/{batch}', [ImportController::class, 'destroy'])->name('import.destroy');

Route::get('/allowances', [AllowanceController::class, 'index'])->name('allowances');
Route::post('/allowances', [AllowanceController::class, 'store'])->name('allowances.store');
Route::put('/allowances/{link}', [AllowanceController::class, 'plan'])->where('link', '[0-9A-Za-z]{26}')->name('allowances.plan');
Route::delete('/allowances/{link}', [AllowanceController::class, 'destroy'])->where('link', '[0-9A-Za-z]{26}')->name('allowances.destroy');

Route::get('/recurring', [RecurringRuleController::class, 'index'])->name('recurring');
Route::post('/recurring', [RecurringRuleController::class, 'store'])->name('recurring.store');
Route::put('/recurring/{recurringRule}', [RecurringRuleController::class, 'update'])->name('recurring.update');
Route::post('/recurring/{recurringRule}/pause', [RecurringRuleController::class, 'pause'])->name('recurring.pause');
Route::delete('/recurring/{recurringRule}', [RecurringRuleController::class, 'destroy'])->name('recurring.destroy');

Route::get('/income', [IncomeSourceController::class, 'index'])->name('income');
Route::post('/income', [IncomeSourceController::class, 'store'])->name('income.store');
Route::put('/income/{incomeSource}', [IncomeSourceController::class, 'update'])->name('income.update');
