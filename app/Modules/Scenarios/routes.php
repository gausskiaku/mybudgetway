<?php

use App\Modules\Scenarios\Http\Controllers\ScenarioController;
use Illuminate\Support\Facades\Route;

Route::get('/what-if', [ScenarioController::class, 'index'])->name('whatif');
Route::post('/what-if', [ScenarioController::class, 'store'])->name('whatif.store');
Route::get('/what-if/compare', [ScenarioController::class, 'compare'])->name('whatif.compare');
Route::get('/what-if/{scenario}', [ScenarioController::class, 'show'])->name('whatif.show');
Route::delete('/what-if/{scenario}', [ScenarioController::class, 'destroy'])->name('whatif.destroy');
Route::post('/what-if/{scenario}/duplicate', [ScenarioController::class, 'duplicate'])->name('whatif.duplicate');
Route::get('/what-if/{scenario}/apply', [ScenarioController::class, 'preview'])->name('whatif.preview');
Route::post('/what-if/{scenario}/apply', [ScenarioController::class, 'apply'])->name('whatif.apply');
