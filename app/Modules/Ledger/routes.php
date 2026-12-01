<?php

use App\Modules\Ledger\Http\Controllers\DueController;
use App\Modules\Ledger\Http\Controllers\IncomeReceiptController;
use App\Modules\Ledger\Http\Controllers\TransactionController;
use Illuminate\Support\Facades\Route;

Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions');
Route::post('/transactions', [TransactionController::class, 'store'])->middleware('throttle:transactions-store')->name('transactions.store');
Route::get('/transactions/{transaction}/edit', [TransactionController::class, 'edit'])->name('transactions.edit');
Route::put('/transactions/{transaction}', [TransactionController::class, 'update'])->name('transactions.update');
Route::delete('/transactions/{transaction}', [TransactionController::class, 'destroy'])->name('transactions.destroy');
Route::post('/transactions/{transaction}/restore', [TransactionController::class, 'restore'])->withTrashed()->name('transactions.restore');
Route::post('/transactions/{transaction}/duplicate', [TransactionController::class, 'duplicate'])->name('transactions.duplicate');
Route::get('/merchant-suggestion', [TransactionController::class, 'suggest'])->middleware('throttle:merchant-suggest')->name('transactions.suggest');

Route::post('/due/confirm-all', [DueController::class, 'confirmAll'])->name('due.confirm-all');
Route::post('/due/{entry}/confirm', [DueController::class, 'confirm'])->name('due.confirm');
Route::post('/due/{entry}/skip', [DueController::class, 'skip'])->name('due.skip');
Route::post('/due/{entry}/unpaid', [DueController::class, 'unpaid'])->name('due.unpaid');
Route::post('/due/{entry}/settle', [DueController::class, 'settle'])->name('due.settle');
Route::post('/due/{entry}/drop', [DueController::class, 'drop'])->name('due.drop');
Route::post('/transactions/{transaction}/unpaid', [DueController::class, 'unpaidTransaction'])->name('transactions.unpaid');
Route::post('/due/{entry}/undo', [DueController::class, 'undo'])->name('due.undo');

Route::post('/income-lines/{entry}/receive', [IncomeReceiptController::class, 'receive'])->name('income.receive');
Route::post('/income-lines/{entry}/cancel', [IncomeReceiptController::class, 'cancel'])->name('income.cancel');
