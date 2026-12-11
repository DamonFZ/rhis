<?php

use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\DictionaryController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Phase 0 uses token-based authentication for shared store tablets.
|
*/

Route::prefix('v1')->group(function (): void {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('api.v1.auth.login');

    Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        Route::get('dictionaries/init', [DictionaryController::class, 'init'])->name('api.v1.dictionaries.init');

        Route::middleware('ability:pad:appointments')->group(function (): void {
            Route::get('appointments', [AppointmentController::class, 'index'])->name('api.v1.appointments.index');
            Route::post('appointments', [AppointmentController::class, 'store'])->name('api.v1.appointments.store');
            Route::put('appointments/{appointment}', [AppointmentController::class, 'update'])->name('api.v1.appointments.update');
            Route::patch('appointments/{appointment}/status', [AppointmentController::class, 'updateStatus'])->name('api.v1.appointments.status');
        });
    });
});
