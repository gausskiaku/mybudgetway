<?php

use App\Modules\Household\Http\Controllers\SplitController;
use Illuminate\Support\Facades\Route;

Route::get('/household', [SplitController::class, 'index'])->name('household');
Route::put('/household/rule', [SplitController::class, 'updateRule'])->name('household.rule');
Route::post('/household/settle', [SplitController::class, 'settle'])->name('household.settle');
Route::delete('/household/settlements/{settlement}', [SplitController::class, 'destroySettlement'])->name('household.settlements.destroy');
Route::post('/household/members/{member}/start', [SplitController::class, 'start'])->name('household.start');
