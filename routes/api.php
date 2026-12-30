<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Controllers\Api\V1\SubmissionController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('/auth/login', [AuthController::class, 'login'])->name('auth.login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::get('/me', [AuthController::class, 'me'])->name('auth.me');

        Route::middleware('role:pegawai')->group(function () {
            Route::get('/services', [ServiceController::class, 'index'])->name('services.index');
            Route::get('/submissions', [SubmissionController::class, 'index'])->name('submissions.index');
            Route::post('/submissions', [SubmissionController::class, 'store'])->name('submissions.store');
            Route::get('/submissions/{ticket_number}', [SubmissionController::class, 'show'])->name('submissions.show');
        });
    });
});
