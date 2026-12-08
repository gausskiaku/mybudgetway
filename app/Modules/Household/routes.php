<?php

use App\Modules\Household\Http\Controllers\SettlementController;
use App\Modules\Household\Http\Controllers\SplitController;
use Illuminate\Support\Facades\Route;

Route::get('/household', [SplitController::class, 'index'])->name('household');
Route::put('/household/rule', [SplitController::class, 'updateRule'])->name('household.rule');
Route::post('/household/settle', [SplitController::class, 'settle'])->name('household.settle');
Route::delete('/household/settlements/{settlement}', [SplitController::class, 'destroySettlement'])->name('household.settlements.destroy');
Route::post('/household/members/{member}/start', [SplitController::class, 'start'])->name('household.start');

// Month-end closing ("péréquation") and the family cash box.
Route::get('/household/closing', [SettlementController::class, 'show'])->name('household.settlement');
Route::post('/household/closing', [SettlementController::class, 'close'])->name('household.settlement.close');
Route::post('/household/closing/{monthSettlement}/settled', [SettlementController::class, 'settled'])->name('household.settlement.settled');
Route::delete('/household/closing/{monthSettlement}', [SettlementController::class, 'reopen'])->name('household.settlement.reopen');
Route::put('/household/closing/settings', [SettlementController::class, 'settings'])->name('household.settlement.settings');
Route::post('/household/cash', [SettlementController::class, 'withdraw'])->name('household.cash.withdraw');
Route::delete('/household/cash/{cashWithdrawal}', [SettlementController::class, 'cancelWithdrawal'])->name('household.cash.cancel');
