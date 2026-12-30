<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'landing')->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::get('/register/lookup', [AuthController::class, 'lookupMaster'])->name('register.lookup');
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/register/request-change', [AuthController::class, 'requestDataChange'])->name('register.request-change');
});

Route::middleware('auth')->group(function () {
    Route::get('/home', fn () => view('home'))->name('home');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});