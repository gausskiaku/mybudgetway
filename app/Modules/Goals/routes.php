<?php

use App\Modules\Goals\Http\Controllers\GoalController;
use App\Modules\Goals\Http\Controllers\GoalProjectController;
use Illuminate\Support\Facades\Route;

Route::get('/goals', [GoalController::class, 'index'])->name('goals');
Route::post('/goals', [GoalController::class, 'store'])->name('goals.store');
Route::get('/goals/{goal}', [GoalController::class, 'show'])->name('goals.show');
Route::put('/goals/{goal}', [GoalController::class, 'update'])->name('goals.update');
Route::delete('/goals/{goal}', [GoalController::class, 'destroy'])->name('goals.destroy');
Route::put('/goals/{goal}/initial', [GoalController::class, 'updateInitial'])->name('goals.initial');
Route::post('/goals/{goal}/status', [GoalController::class, 'status'])->name('goals.status');
Route::post('/goals/{goal}/movements', [GoalController::class, 'storeMovement'])->name('goals.movements.store');
Route::delete('/goals/{goal}/movements/{movement}', [GoalController::class, 'destroyMovement'])->name('goals.movements.destroy');
Route::post('/goals/{goal}/image', [GoalController::class, 'uploadImage'])->middleware('throttle:goal-image')->name('goals.image.store');
Route::get('/goals/{goal}/image', [GoalController::class, 'image'])->name('goals.image');

Route::post('/goals/{goal}/items', [GoalProjectController::class, 'storeItem'])->name('goals.items.store');
Route::put('/goals/{goal}/items/{item}', [GoalProjectController::class, 'updateItem'])->name('goals.items.update');
Route::delete('/goals/{goal}/items/{item}', [GoalProjectController::class, 'destroyItem'])->name('goals.items.destroy');
Route::post('/goals/{goal}/funding', [GoalProjectController::class, 'storeFunding'])->name('goals.funding.store');
Route::delete('/goals/{goal}/funding/{fundingSource}', [GoalProjectController::class, 'destroyFunding'])->name('goals.funding.destroy');
