<?php

use App\Http\Controllers\ManagementController;
use App\Http\Middleware\ActiveBranch;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');
Route::middleware([ActiveBranch::class])->group(function () {
    Route::post('/admin/sede', [ManagementController::class, 'select'])->name('select-site');
});
