<?php

use App\Modules\Wealth\Http\Controllers\WealthController;
use Illuminate\Support\Facades\Route;

Route::get('/wealth', [WealthController::class, 'index'])->name('wealth');
Route::post('/wealth/assets', [WealthController::class, 'storeAsset'])->name('wealth.assets.store');
Route::put('/wealth/assets/{asset}', [WealthController::class, 'updateAsset'])->name('wealth.assets.update');
Route::post('/wealth/assets/{asset}/archive', [WealthController::class, 'archiveAsset'])->name('wealth.assets.archive');
Route::delete('/wealth/assets/{asset}', [WealthController::class, 'destroyAsset'])->name('wealth.assets.destroy');
Route::post('/wealth/assets/{asset}/values', [WealthController::class, 'storeValue'])->name('wealth.values.store');
Route::post('/wealth/reconcile', [WealthController::class, 'reconcile'])->name('wealth.reconcile');
Route::delete('/wealth/reconcile/{reconciliation}', [WealthController::class, 'destroyReconciliation'])->name('wealth.reconcile.destroy');
