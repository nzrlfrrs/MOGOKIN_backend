<?php

use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return redirect()->route('admin.login');
});

// Rute Autentikasi Admin Web
Route::prefix('admin')->name('admin.')->group(function () {
    Route::get('/login', [AdminAuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->middleware('throttle:6,1')->name('login.post');
    Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');

    Route::get('/', function () {
        return redirect()->route('admin.overview');
    });

    // Grup terproteksi sesi auth web + peran admin
    Route::middleware(['auth', 'admin'])->group(function () {
        Route::get('/overview', [\App\Http\Controllers\Admin\OverviewController::class, 'index'])->name('overview');
        Route::get('/montir-sebaran', [\App\Http\Controllers\Admin\OverviewController::class, 'montirSebaran'])->name('montir-sebaran');

        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{id}', [AdminUserController::class, 'show'])->whereNumber('id')->name('users.show');

        // Modul A03: Data Bengkel Mitra (Fleksibel: Profil, Verifikasi, & Transaksi)
        Route::get('/bengkel', [\App\Http\Controllers\Admin\VerificationController::class, 'index'])->name('bengkel.index');
        Route::get('/bengkel/{id}', [\App\Http\Controllers\Admin\VerificationController::class, 'show'])->whereNumber('id')->name('bengkel.show');
        Route::post('/bengkel/{id}/approve', [\App\Http\Controllers\Admin\VerificationController::class, 'approve'])->whereNumber('id')->name('bengkel.approve');
        Route::post('/bengkel/{id}/reject', [\App\Http\Controllers\Admin\VerificationController::class, 'reject'])->whereNumber('id')->name('bengkel.reject');
        Route::get('/bengkel/{id}/document/{type}', [\App\Http\Controllers\Admin\VerificationController::class, 'showDocument'])->whereNumber('id')->name('bengkel.document');


        // Modul A04: Transaksi & Rekonsiliasi Finansial
        Route::get('/transaksi', [\App\Http\Controllers\Admin\TransactionController::class, 'index'])->name('transaksi.index');
        Route::get('/transaksi/export-csv', [\App\Http\Controllers\Admin\TransactionController::class, 'exportCsv'])->name('transaksi.export-csv');
        Route::get('/transaksi/print', [\App\Http\Controllers\Admin\TransactionController::class, 'printReport'])->name('transaksi.print');

        Route::get('/komisi', [\App\Http\Controllers\Admin\CommissionController::class, 'index'])->name('komisi.index');
        Route::post('/komisi/generate', [\App\Http\Controllers\Admin\CommissionController::class, 'generate'])->name('komisi.generate');
        Route::post('/komisi/{id}/approve', [\App\Http\Controllers\Admin\CommissionController::class, 'approve'])->whereNumber('id')->name('komisi.approve');
        Route::post('/komisi/{id}/reject', [\App\Http\Controllers\Admin\CommissionController::class, 'reject'])->whereNumber('id')->name('komisi.reject');
        Route::get('/komisi/{id}/proof', [\App\Http\Controllers\Admin\CommissionController::class, 'showProof'])->whereNumber('id')->name('komisi.proof');

        // Modul A05: Detail Order & Timeline
        Route::get('/orders/{id}', [\App\Http\Controllers\Admin\OrderController::class, 'show'])->whereNumber('id')->name('orders.show');

        // Modul M4: Pusat Notifikasi (riwayat & rekap notifikasi status servis)
        Route::get('/notifikasi', [\App\Http\Controllers\Admin\NotificationController::class, 'index'])->name('notifikasi.index');

        // Modul Administrator Internal & Pengaturan Tarif
        Route::get('/tarif', [\App\Http\Controllers\Admin\PricingController::class, 'index'])->name('tarif.index');
        Route::put('/tarif', [\App\Http\Controllers\Admin\PricingController::class, 'update'])->name('tarif.update');
        Route::get('/app-release', [\App\Http\Controllers\Admin\AppReleaseController::class, 'index'])->name('app-release.index');
        Route::post('/app-release', [\App\Http\Controllers\Admin\AppReleaseController::class, 'store'])->name('app-release.store');
        Route::delete('/app-release', [\App\Http\Controllers\Admin\AppReleaseController::class, 'destroy'])->name('app-release.destroy');
        Route::get('/administrators', [\App\Http\Controllers\Admin\AdministratorController::class, 'index'])->name('administrators.index');
        Route::get('/administrators/{id}', [\App\Http\Controllers\Admin\AdministratorController::class, 'show'])->whereNumber('id')->name('administrators.show');
        Route::get('/aktivitas', [\App\Http\Controllers\Admin\AdminActivityLogController::class, 'index'])->name('aktivitas.index');

        // Modul A06: Manajemen Pengguna (Customer, Mitra, Montir)
        Route::patch('/users/{id}/toggle-status', [\App\Http\Controllers\Admin\UserController::class, 'toggleStatus'])->whereNumber('id')->name('users.toggle-status');
        Route::delete('/users/{id}', [\App\Http\Controllers\Admin\UserController::class, 'destroy'])->whereNumber('id')->name('users.destroy');
    });
});
