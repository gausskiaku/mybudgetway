<?php

use App\Modules\Circles\Http\Controllers\CircleController;
use Illuminate\Support\Facades\Route;

Route::get('/circles', [CircleController::class, 'index'])->name('circles');
Route::post('/circles', [CircleController::class, 'store'])->name('circles.store');
Route::get('/circles/{circle}', [CircleController::class, 'show'])->name('circles.show');
Route::put('/circles/{circle}', [CircleController::class, 'update'])->name('circles.update');
Route::post('/circles/{circle}/status', [CircleController::class, 'status'])->name('circles.status');
Route::delete('/circles/{circle}', [CircleController::class, 'destroy'])->name('circles.destroy');
Route::post('/circles/{circle}/turns/{round}/{type}', [CircleController::class, 'confirm'])->name('circles.confirm');
Route::delete('/circles/{circle}/movements/{movement}', [CircleController::class, 'undo'])->name('circles.undo');
