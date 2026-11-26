<?php

use App\Modules\Workspaces\Http\Controllers\InvitationController;
use App\Modules\Workspaces\Http\Controllers\MemberController;
use App\Modules\Workspaces\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/settings', [WorkspaceController::class, 'edit'])->name('settings');
Route::put('/settings', [WorkspaceController::class, 'update'])->name('settings.update');
Route::put('/settings/rate', [WorkspaceController::class, 'updateRate'])->name('settings.rate');
Route::delete('/', [WorkspaceController::class, 'destroy'])->name('destroy');

Route::get('/activity', [WorkspaceController::class, 'activity'])->name('activity');
Route::get('/members', [MemberController::class, 'index'])->name('members');
Route::put('/members/{member}', [MemberController::class, 'updateRole'])->where('member', '[0-9A-Za-z]{26}')->name('members.role');
Route::delete('/members/{member}', [MemberController::class, 'destroy'])->where('member', '[0-9A-Za-z]{26}')->name('members.remove');
Route::post('/leave', [MemberController::class, 'leave'])->name('leave');
Route::post('/transfer', [MemberController::class, 'transfer'])->name('transfer');

Route::post('/invitations', [InvitationController::class, 'store'])->middleware('throttle:invitations')->name('invitations.store');
Route::delete('/invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');
