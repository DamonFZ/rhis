<?php

use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ConsumptionController;
use App\Http\Controllers\Api\V1\DictionaryController;
use App\Http\Controllers\Api\V1\PatientController;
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

        Route::middleware('ability:pad:patients')->group(function (): void {
            Route::get('patients', [PatientController::class, 'index'])->name('api.v1.patients.index');
            Route::post('patients', [PatientController::class, 'store'])->name('api.v1.patients.store');
            Route::get('patients/{patient}', [PatientController::class, 'show'])->name('api.v1.patients.show');
            Route::post('patients/{patient}/packages/purchase', [PatientController::class, 'purchase'])->name('api.v1.patients.packages.purchase');
            Route::post('patients/{patient}/packages/{package}/upgrade', [PatientController::class, 'upgrade'])->name('api.v1.patients.packages.upgrade');
        });

        Route::middleware('ability:pad:consumptions')->group(function (): void {
            Route::get('consumptions', [ConsumptionController::class, 'index'])->name('api.v1.consumptions.index');
            Route::post('consumptions/deduct', [ConsumptionController::class, 'deduct'])->name('api.v1.consumptions.deduct');
            Route::post('consumptions/anonymous', [ConsumptionController::class, 'anonymous'])->name('api.v1.consumptions.anonymous');
        });
    });
});
