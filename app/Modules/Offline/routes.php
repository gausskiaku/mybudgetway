<?php

use App\Modules\Offline\Http\Controllers\OfflineController;
use Illuminate\Support\Facades\Route;

/*
| Offline mode (inside /w/{workspace}, members only):
| - the latest figures, kept encrypted on the device to read without a connection
|   (stops when the admin switches the offline mode off);
| - incomes and expenses typed without a connection, sent once it is back
|   (idempotent; still accepted when the mode is off, so nothing waiting is lost).
*/
Route::get('/offline/snapshot', [OfflineController::class, 'snapshot'])->middleware(['feature:offline', 'throttle:offline-snapshot'])->name('offline.snapshot');
Route::post('/offline/transactions', [OfflineController::class, 'sync'])->middleware('throttle:offline-sync')->name('offline.sync');
