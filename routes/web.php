<?php

use App\Http\Controllers\AdminWorkspaceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\SuperAdminController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request, AuthController $authController) {
    if ($request->user()) {
        return $authController->redirectByRole($request->user());
    }

    return redirect()->route('login');
})->name('landing');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);

    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::get('/register/lookup', [AuthController::class, 'lookupMaster'])->name('register.lookup');
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/register/request-change', [AuthController::class, 'requestDataChange'])->name('register.request-change');
});

Route::middleware('auth')->group(function () {
    Route::get('/home', fn (Request $request, AuthController $authController) => $authController->redirectByRole($request->user()))->name('home');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Portal ASN (pegawai)
    Route::middleware('role:pegawai')->prefix('portal')->name('portal.')->group(function () {
        Route::get('/', [PortalController::class, 'index'])->name('index');
        Route::post('/submissions', [PortalController::class, 'store'])->name('submissions.store');
        Route::get('/submissions/{submission}/attachments/{index}', [PortalController::class, 'downloadAttachment'])->name('submissions.attachment');
    });

    // Workspace Admin Divisi (wajib sesi aktif divisi valid)
    Route::middleware(['role:admin', 'division.session'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/workspace', [AdminWorkspaceController::class, 'index'])->name('workspace');
        Route::post('/submissions/{submission}/claim', [AdminWorkspaceController::class, 'claim'])->name('submissions.claim');
        Route::post('/submissions/{submission}/approve', [AdminWorkspaceController::class, 'approve'])->name('submissions.approve');
        Route::post('/submissions/{submission}/reject', [AdminWorkspaceController::class, 'reject'])->name('submissions.reject');
        Route::get('/submissions/{submission}/attachments/{index}', [AdminWorkspaceController::class, 'downloadAttachment'])->name('submissions.attachment');
    });

    // Panel Super Admin
    Route::middleware('role:super_admin')->prefix('super-admin')->name('super_admin.')->group(function () {
        Route::get('/', [SuperAdminController::class, 'index'])->name('index');

        Route::post('/services', [SuperAdminController::class, 'storeService'])->name('services.store');
        Route::put('/services/{service}', [SuperAdminController::class, 'updateService'])->name('services.update');
        Route::delete('/services/{service}', [SuperAdminController::class, 'destroyService'])->name('services.destroy');
        Route::post('/services/{service}/new-version', [SuperAdminController::class, 'newVersion'])->name('services.new_version');

        Route::post('/services/{service}/steps', [SuperAdminController::class, 'storeStep'])->name('steps.store');
        Route::put('/services/{service}/steps/{step}', [SuperAdminController::class, 'updateStep'])->name('steps.update');
        Route::delete('/services/{service}/steps/{step}', [SuperAdminController::class, 'destroyStep'])->name('steps.destroy');

        Route::post('/services/{service}/rules', [SuperAdminController::class, 'storeRuleAssignment'])->name('rules.store');
        Route::put('/services/{service}/rules/{assignment}', [SuperAdminController::class, 'updateRuleAssignment'])->name('rules.update');
        Route::delete('/services/{service}/rules/{assignment}', [SuperAdminController::class, 'destroyRuleAssignment'])->name('rules.destroy');

        Route::get('/submissions/{submission}/attachments/{index}', [AdminWorkspaceController::class, 'downloadAttachment'])->name('submissions.attachment');
    });
});
