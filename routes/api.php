<?php

use App\Http\Controllers\Api\ClipStatusController;
use App\Http\Controllers\Api\DownloadController;
use App\Http\Controllers\Api\JobStatusController;
use App\Http\Middleware\EnsureEmailVerificationAccess;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:web', EnsureEmailVerificationAccess::class])->group(function () {
    Route::get('/clips/{clip}/status', [ClipStatusController::class, 'show'])->name('api.clips.status');
    Route::get('/jobs/{job}/status', [JobStatusController::class, 'show'])->name('api.jobs.status');
    Route::get('/download/{asset}', [DownloadController::class, 'show'])->name('api.download');
});
