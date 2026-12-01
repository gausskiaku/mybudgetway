<?php

use App\Modules\Planning\Http\Controllers\AllowanceController;
use App\Modules\Planning\Http\Controllers\CategoryController;
use App\Modules\Planning\Http\Controllers\ImportController;
use App\Modules\Planning\Http\Controllers\IncomeSourceController;
use App\Modules\Planning\Http\Controllers\PlanLineController;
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

Route::post('/planning/lines', [PlanLineController::class, 'store'])->name('planning.lines.store');
Route::get('/planning/catalogue', [PlanLineController::class, 'catalogue'])->name('planning.catalogue');
Route::post('/planning/catalogue', [PlanLineController::class, 'storeCatalogue'])->name('planning.catalogue.store');
Route::post('/planning/assign', [PlanLineController::class, 'assign'])->name('planning.assign');
Route::post('/planning/fixed', [PlanLineController::class, 'fixed'])->name('planning.fixed');
Route::post('/planning/change-from', [PlanLineController::class, 'changeFrom'])->name('planning.change-from');

Route::get('/categories', [CategoryController::class, 'index'])->name('categories');
Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
Route::get('/categories/{category}/edit', [CategoryController::class, 'edit'])->name('categories.edit');
Route::put('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');
Route::post('/categories/{category}/archive', [CategoryController::class, 'archive'])->name('categories.archive');
Route::post('/categories/{category}/restore', [CategoryController::class, 'restore'])->name('categories.restore');
Route::post('/categories/{category}/move', [CategoryController::class, 'move'])->name('categories.move');
Route::delete('/categories/{category}', [CategoryController::class, 'destroy'])->name('categories.destroy');

Route::get('/import', [ImportController::class, 'index'])->middleware('feature:import')->name('import');
Route::post('/import', [ImportController::class, 'store'])->middleware('throttle:import')->middleware('feature:import')->name('import.store');
Route::get('/import/template', [ImportController::class, 'template'])->middleware('feature:import')->name('import.template');
Route::get('/import/{batch}', [ImportController::class, 'show'])->middleware('feature:import')->name('import.show');
Route::post('/import/{batch}/confirm', [ImportController::class, 'confirm'])->middleware('feature:import')->name('import.confirm');
Route::post('/import/{batch}/undo', [ImportController::class, 'undo'])->middleware('feature:import')->name('import.undo');
Route::delete('/import/{batch}', [ImportController::class, 'destroy'])->middleware('feature:import')->name('import.destroy');

Route::get('/allowances', [AllowanceController::class, 'index'])->middleware('feature:allowance')->name('allowances');
Route::post('/allowances', [AllowanceController::class, 'store'])->middleware('feature:allowance')->name('allowances.store');
Route::put('/allowances/{link}', [AllowanceController::class, 'plan'])->where('link', '[0-9A-Za-z]{26}')->middleware('feature:allowance')->name('allowances.plan');
Route::post('/allowances/{link}/extend', [AllowanceController::class, 'extend'])->where('link', '[0-9A-Za-z]{26}')->middleware('feature:allowance')->name('allowances.extend');
Route::delete('/allowances/{link}', [AllowanceController::class, 'destroy'])->where('link', '[0-9A-Za-z]{26}')->middleware('feature:allowance')->name('allowances.destroy');

Route::get('/recurring', [RecurringRuleController::class, 'index'])->name('recurring');
Route::post('/recurring', [RecurringRuleController::class, 'store'])->name('recurring.store');
Route::put('/recurring/{recurringRule}', [RecurringRuleController::class, 'update'])->name('recurring.update');
Route::post('/recurring/{recurringRule}/pause', [RecurringRuleController::class, 'pause'])->name('recurring.pause');
Route::delete('/recurring/{recurringRule}', [RecurringRuleController::class, 'destroy'])->name('recurring.destroy');

Route::get('/income', [IncomeSourceController::class, 'index'])->name('income');
Route::post('/income', [IncomeSourceController::class, 'store'])->name('income.store');
Route::put('/income/{incomeSource}', [IncomeSourceController::class, 'update'])->name('income.update');
Route::put('/income/{incomeSource}/schedule', [IncomeSourceController::class, 'schedule'])->name('income.schedule');
Route::post('/income/{incomeSource}/archive', [IncomeSourceController::class, 'archive'])->name('income.archive');
Route::post('/income/{incomeSource}/restore', [IncomeSourceController::class, 'restore'])->name('income.restore');
Route::delete('/income/{incomeSource}', [IncomeSourceController::class, 'destroy'])->name('income.destroy');
