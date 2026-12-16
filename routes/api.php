<?php

use App\Http\Controllers\Api\V1\AppointmentController;
use App\Http\Controllers\Api\V1\AppVersionController;
use App\Http\Controllers\Api\V1\AssessmentController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ConsumptionController;
use App\Http\Controllers\Api\V1\DictionaryController;
use App\Http\Controllers\Api\V1\ImagingController;
use App\Http\Controllers\Api\V1\PatientController;
use App\Http\Controllers\Api\V1\SpineMappingController;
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

    // OTA 版本检测与下载为公开只读接口，不要求登录 Token。
    Route::get('app/version/check', [AppVersionController::class, 'check'])->name('api.v1.app.version.check');
    Route::get('app/version/{id}/download', [AppVersionController::class, 'download'])->name('api.v1.app.version.download')->whereNumber('id');

    Route::middleware(['auth:sanctum', 'active.user'])->group(function (): void {
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
        Route::get('auth/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        Route::get('dictionaries/init', [DictionaryController::class, 'init'])->name('api.v1.dictionaries.init');
        Route::get('tools/spine-mapping', [SpineMappingController::class, 'show'])->name('api.v1.tools.spine-mapping');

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

        Route::middleware('ability:pad:assessments')->group(function (): void {
            Route::get('assessments', [AssessmentController::class, 'index'])->name('api.v1.assessments.index');
            Route::get('assessments/{assessment}', [AssessmentController::class, 'show'])->name('api.v1.assessments.show');
            Route::get('patients/{patientId}/assessments', [AssessmentController::class, 'patientIndex'])->name('api.v1.patients.assessments.index');
            Route::post('patients/{patientId}/assessments', [AssessmentController::class, 'store'])->name('api.v1.patients.assessments.store');
            Route::post('patients/{patientId}/assessments/compare', [AssessmentController::class, 'compare'])->name('api.v1.patients.assessments.compare');
            Route::put('assessments/{assessment}', [AssessmentController::class, 'update'])->name('api.v1.assessments.update');
            // 兼容 multipart 文件上传：POST 携带 _method=PUT（或直接 POST）走同一更新逻辑。
            Route::post('assessments/{assessment}', [AssessmentController::class, 'update'])->name('api.v1.assessments.update.multipart');
        });

        Route::middleware('ability:pad:imaging')->group(function (): void {
            Route::get('imaging', [ImagingController::class, 'index'])->name('api.v1.imaging.index');
            Route::get('imaging/{imaging}', [ImagingController::class, 'show'])->name('api.v1.imaging.show');
            Route::get('patients/{patientId}/imaging', [ImagingController::class, 'patientIndex'])->name('api.v1.patients.imaging.index');
            Route::post('patients/{patientId}/imaging', [ImagingController::class, 'store'])->name('api.v1.patients.imaging.store');
            Route::get('patients/{patientId}/imaging/compare', [ImagingController::class, 'compare'])->name('api.v1.patients.imaging.compare');
            Route::put('imaging/{imaging}', [ImagingController::class, 'update'])->name('api.v1.imaging.update');
            // 兼容 multipart 文件上传：POST 携带 _method=PUT（或直接 POST）走同一更新逻辑。
            Route::post('imaging/{imaging}', [ImagingController::class, 'update'])->name('api.v1.imaging.update.multipart');
        });
    });
});
