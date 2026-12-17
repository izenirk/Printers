<?php

/*
| Веб-маршруты: HTML-оболочка SPA, POST логина/выхода, именованные GET под Vue Router.
| Данные для экранов — не из этих GET напрямую, а из GET /api/spa/bootstrap (см. SpaBootstrapController).
| Группа auth: страницы приложения + формы изменения данных (часть только для senior).
*/

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Api\SpaBootstrapController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CabinetController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeviceController;
use App\Http\Controllers\HardwareModelController;
use App\Http\Controllers\MakerController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\SpaShellController;
use App\Http\Controllers\SupplyController;
use App\Http\Controllers\TransferOperationController;
use App\Http\Controllers\TypeController;
use App\Http\Controllers\UserManagementController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('/site.webmanifest', function () {
    $name = config('app.name');

    return response()->json([
        'name' => $name,
        'short_name' => Str::limit($name, 12, ''),
        'description' => 'Учёт принтеров, расходных материалов и заявок',
        'start_url' => url('/'),
        'scope' => url('/'),
        'display' => 'browser',
        'background_color' => '#f5f5f5',
        'theme_color' => '#1a365d',
        'icons' => [
            [
                'src' => url('/favicon.svg'),
                'type' => 'image/svg+xml',
                'sizes' => 'any',
                'purpose' => 'any',
            ],
            [
                'src' => url('/favicon.svg'),
                'type' => 'image/svg+xml',
                'sizes' => 'any',
                'purpose' => 'maskable',
            ],
        ],
    ], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        ->header('Content-Type', 'application/manifest+json; charset=utf-8');
})->name('site.manifest');

Route::get('/api/spa/bootstrap', SpaBootstrapController::class)->name('spa.bootstrap');

Route::post('/', [LoginController::class, 'login']);
Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
Route::post('/users', [UserManagementController::class, 'store'])->name('users.store');

Route::get('/', SpaShellController::class)->name('login');

Route::middleware('auth')->group(function () {
    /* Имена маршрутов для redirect()->route() и url(); отдают SPA-оболочку. */
    Route::get('/dashboard', SpaShellController::class)->name('dashboard');
    Route::get('/applications', SpaShellController::class)->name('applications.index');
    Route::get('/applications/create', SpaShellController::class)->name('applications.create');
    Route::post('/applications', [ApplicationController::class, 'store'])->name('applications.store');
    Route::get('/applications/{application}', SpaShellController::class)->name('applications.show');
    Route::get('/applications/{application}/file', [ApplicationController::class, 'downloadFile'])->name('applications.file');
    Route::get('/devices', SpaShellController::class)->name('devices.index');
    Route::get('/devices/create', SpaShellController::class)->name('devices.create');
    Route::get('/devices/{device}/edit', SpaShellController::class)->name('devices.edit');
    Route::get('/supplies', SpaShellController::class)->name('supplies.index');
    Route::get('/archive', SpaShellController::class)->name('archive.index');
    Route::get('/archived', SpaShellController::class)->name('archived.index');
    Route::get('/handbooks', SpaShellController::class)->name('handbooks.index');
    Route::get('/analytics', SpaShellController::class)->name('analytics.index');
    Route::get('/analytics/supplies', SpaShellController::class)->name('analytics.supplies');
    Route::get('/analytics/toner', SpaShellController::class)->name('analytics.toner');
    Route::get('/analytics/charts', SpaShellController::class)->name('analytics.charts');
    Route::get('/analytics/metrics', SpaShellController::class)->name('analytics.metrics');
    Route::get('/analytics/availability', SpaShellController::class)->name('analytics.availability');
    Route::get('/analytics/employees', SpaShellController::class)->name('analytics.employees');
    Route::get('/analytics/applications', SpaShellController::class)->name('analytics.applications');
    Route::get('/reports', SpaShellController::class)->name('reports.index');
    Route::get('/reports/completed-applications', SpaShellController::class)->name('reports.completed-applications');
    Route::get('/monitoring', SpaShellController::class)->name('monitoring.index');
    Route::middleware('senior')->get('/users', SpaShellController::class)->name('users.index');
    Route::get('/transfer-operations', SpaShellController::class)->name('transfer-operations.index');
    Route::get('/transfer-operations/create', SpaShellController::class)->name('transfer-operations.create');

    Route::get('/devices/report', [DeviceController::class, 'report'])->name('devices.report');
    Route::get('/devices/{device}/compatible-supplies', [DeviceController::class, 'compatibleSupplies'])->name('devices.compatible-supplies');
    Route::get('/supplies/report', [SupplyController::class, 'report'])->name('supplies.report');
    Route::get('/analytics/supplies/export', [AnalyticsController::class, 'suppliesExport'])->name('analytics.supplies.export');
    Route::get('/analytics/toner/export', [AnalyticsController::class, 'tonerExport'])->name('analytics.toner.export');
    Route::get('/analytics/applications/export', [AnalyticsController::class, 'applicationsExport'])->name('analytics.applications.export');

    Route::middleware('senior')->post('/dashboard/scripts/{script}', [DashboardController::class, 'runScript'])->name('dashboard.scripts.run');

    Route::middleware('senior')->group(function () {
        Route::post('/devices', [DeviceController::class, 'store'])->name('devices.store');
        Route::put('/devices/{device}', [DeviceController::class, 'update'])->name('devices.update');
        Route::post('/devices/archive-bulk', [DeviceController::class, 'archiveBulk'])->name('devices.archive-bulk');
        Route::post('/devices/restore-preview', [DeviceController::class, 'restorePreview'])->name('devices.restore-preview');
        Route::post('/devices/restore-bulk', [DeviceController::class, 'restoreBulk'])->name('devices.restore-bulk');
        Route::post('/devices/{device}/archive', [DeviceController::class, 'archive'])->name('devices.archive');
        Route::post('/devices/{device}/restore', [DeviceController::class, 'restore'])->name('devices.restore');
        Route::post('/devices/{device}/delete', [DeviceController::class, 'destroy'])->name('devices.destroy-post');
        Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('devices.destroy');
    });

    Route::middleware('senior')->group(function () {
        Route::post('/supplies', [SupplyController::class, 'store'])->name('supplies.store');
        Route::put('/supplies/{supply}', [SupplyController::class, 'update'])->name('supplies.update');
        Route::post('/supplies/{supply}/delete', [SupplyController::class, 'destroy'])->name('supplies.destroy-post');
        Route::delete('/supplies/{supply}', [SupplyController::class, 'destroy'])->name('supplies.destroy');
        Route::post('/supplies/restore-bulk', [SupplyController::class, 'restoreBulk'])->name('supplies.restore-bulk');
        Route::post('/supplies/{supply}/archive', [SupplyController::class, 'archive'])->name('supplies.archive');
        Route::post('/supplies/{supply}/restore', [SupplyController::class, 'restore'])->name('supplies.restore');
    });

    Route::put('/applications', [ApplicationController::class, 'updateWithoutId'])->name('applications.update-missing-id');
    Route::put('/applications/{application}', [ApplicationController::class, 'update'])->name('applications.update');

    Route::post('/monitoring/discover', [MonitoringController::class, 'discover'])->name('monitoring.discover');
    Route::post('/monitoring/toner', [MonitoringController::class, 'toner'])->name('monitoring.toner');
    Route::post('/monitoring/toner-cached-bulk', [MonitoringController::class, 'tonerCachedBulk'])->name('monitoring.toner-cached-bulk');

    Route::middleware('senior')->post('/analytics/collect-toner', [AnalyticsController::class, 'runCollectToner'])->name('analytics.collect-toner.run');

    Route::middleware('senior')->group(function () {
        Route::resource('cabinets', CabinetController::class)->except('show');
        Route::resource('makers', MakerController::class)->except('show');
        Route::resource('hardware-models', HardwareModelController::class)->parameters(['hardware-models' => 'hardware_model'])->except('show');
        Route::resource('types', TypeController::class)->except('show');
        Route::post('/cabinets/{cabinet}/delete', [CabinetController::class, 'destroy'])->name('cabinets.destroy-post');
        Route::post('/makers/{maker}/delete', [MakerController::class, 'destroy'])->name('makers.destroy-post');
        Route::post('/types/{type}/delete', [TypeController::class, 'destroy'])->name('types.destroy-post');
        Route::post('/hardware-models/{hardware_model}/delete', [HardwareModelController::class, 'destroy'])->name('hardware-models.destroy-post');
        Route::post('/devices/archive-delete-bulk', [DeviceController::class, 'deleteBulkFromArchive'])->name('devices.delete-bulk');
        Route::post('/supplies/archive-delete-bulk', [SupplyController::class, 'deleteBulkFromArchive'])->name('supplies.delete-bulk');
        Route::post('/transfer-operations', [TransferOperationController::class, 'store'])->name('transfer-operations.store');
        Route::get('/transfer-operations/{transfer_operation}/document', [TransferOperationController::class, 'downloadDocument'])->name('transfer-operations.document');
        Route::post('/transfer-operations/{transfer_operation}/delete', [TransferOperationController::class, 'destroy'])->name('transfer-operations.destroy-post');
        Route::delete('/transfer-operations/{transfer_operation}', [TransferOperationController::class, 'destroy'])->name('transfer-operations.destroy');
        Route::put('/users/{user}/role', [UserManagementController::class, 'updateRole'])->name('users.update-role');
    });
});

// Любой остальной путь под тем же SPA (глубокие ссылки, обновление страницы).
Route::get('/{path}', SpaShellController::class)->where('path', '.*');
