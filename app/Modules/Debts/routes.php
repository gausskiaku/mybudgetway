<?php

use App\Modules\Debts\Http\Controllers\DebtController;
use Illuminate\Support\Facades\Route;

Route::get('/debts', [DebtController::class, 'index'])->name('debts');
Route::post('/debts', [DebtController::class, 'store'])->name('debts.store');
Route::get('/debts/plan', [DebtController::class, 'plan'])->name('debts.plan');
Route::get('/debts/{debt}', [DebtController::class, 'show'])->name('debts.show');
Route::put('/debts/{debt}', [DebtController::class, 'update'])->name('debts.update');
Route::delete('/debts/{debt}', [DebtController::class, 'destroy'])->name('debts.destroy');
Route::post('/debts/{debt}/status', [DebtController::class, 'status'])->name('debts.status');
Route::post('/debts/{debt}/payments', [DebtController::class, 'storePayment'])->name('debts.payments.store');
Route::delete('/debts/{debt}/payments/{payment}', [DebtController::class, 'destroyPayment'])->name('debts.payments.destroy');
Route::post('/debts/{debt}/schedule', [DebtController::class, 'storeSchedule'])->name('debts.schedule.store');
Route::delete('/debts/{debt}/schedule/{schedule}', [DebtController::class, 'destroySchedule'])->name('debts.schedule.destroy');
Route::post('/debts/{debt}/schedule/{schedule}/confirm', [DebtController::class, 'confirmSchedule'])->name('debts.schedule.confirm');
