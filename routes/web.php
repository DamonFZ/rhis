<?php

use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

Route::prefix('mobile')->middleware(['web', 'set.mobile.locale', 'wechat.proxy.auth'])->group(function () {
    Route::get('bind', [\App\Http\Controllers\Mobile\AuthController::class, 'bindConfirm'])->name('mobile.bind');
});

// 动态分配中间件
$mobileMiddlewares = ['web', 'set.mobile.locale', 'wechat.proxy.auth'];

Route::prefix('mobile')->middleware($mobileMiddlewares)->group(function () {
    Route::get('lang/{locale}', [\App\Http\Controllers\Mobile\LocaleController::class, 'switch'])->name('mobile.lang.switch');
    Route::get('dashboard', [\App\Http\Controllers\Mobile\DashboardController::class, 'index'])->name('mobile.dashboard');
    Route::get('packages', [\App\Http\Controllers\Mobile\PackageController::class, 'index'])->name('mobile.packages');
    Route::get('usage-history', [\App\Http\Controllers\Mobile\UsageHistoryController::class, 'index'])->name('mobile.usage_history');
    Route::get('reports', [\App\Http\Controllers\Mobile\ReportController::class, 'index'])->name('mobile.reports');
    Route::get('reports/{id}', [\App\Http\Controllers\Mobile\ReportController::class, 'show'])->name('mobile.reports.show');
    Route::get('records', [\App\Http\Controllers\Mobile\ImagingController::class, 'index'])->name('mobile.records.index');
    Route::get('records/compare', [\App\Http\Controllers\Mobile\ImagingController::class, 'compare'])->name('mobile.records.compare');
});

Route::get('/spine-mapping-standalone', function (\App\Services\SpineMappingService $spineMappingService) {
    $spineMapping = $spineMappingService->data();
    $spineData = collect($spineMapping['segments'])->keyBy('id')->all();

    return view('spine-mapping-standalone', compact('spineMapping', 'spineData'));
})->name('spine.mapping.standalone')->middleware(['web', 'auth']);
