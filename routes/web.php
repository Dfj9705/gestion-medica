<?php

use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ManagementController;
use App\Http\Controllers\StaffController;
use App\Http\Middleware\ActiveBranch;
use App\Services\Reports;
use App\Services\Results;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');
Route::middleware([ActiveBranch::class])->group(function () {
    Route::post('/admin/sede', [ManagementController::class, 'select'])->name('select-site');
    Route::match(['post', 'delete'], '/admin/estructura/{kind}/{id?}', [ManagementController::class, 'structure'])->whereIn('kind', ['organization', 'brand', 'branch'])->whereNumber('id')->name('structure');
    Route::prefix('/admin/sedes/{site}')->where(['site' => '[0-9]+'])->name('site.')->group(function () {
        Route::post('/documentos/{module}', [DocumentController::class, 'store'])->whereIn('module', array_keys(config('access.modules')))->name('upload');
        Route::get('/descargas/{document}', [DocumentController::class, 'download'])->whereNumber('document')->name('download');
        Route::get('/exportaciones/{module}', [DocumentController::class, 'export'])->whereIn('module', array_keys(config('access.modules')))->name('export');
        Route::post('/roles', [StaffController::class, 'roles'])->name('roles');
        Route::post('/datos', [ManagementController::class, 'settingsForSite'])->name('settings');
        Route::get('/logo', [ManagementController::class, 'logo'])->name('logo');
        Route::match(['post', 'delete'], '/personal', [StaffController::class, 'save'])->name('staff');
        Route::post('/cuenta/{employee}', [StaffController::class, 'account'])->whereNumber('employee')->name('account');
    });
});
Route::get('/verificar/{token}', [Reports::class, 'verify'])->where('token', '[0-9a-f]{64}')->middleware('throttle:30,1')->name('report.verify');
Route::get('/admin/original/{result}/{file}', [Results::class, 'preview'])->whereNumber(['result', 'file'])->middleware(ActiveBranch::class)->name('result.preview');
