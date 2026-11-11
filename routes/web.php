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
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::patch('/users/{user}/toggle', [AdminUserController::class, 'toggleActive'])->name('users.toggle');

        // Modul A03: Data Bengkel Mitra (Fleksibel: Profil, Verifikasi, & Transaksi)
        Route::get('/bengkel', [\App\Http\Controllers\Admin\VerificationController::class, 'index'])->name('bengkel.index');
        Route::get('/bengkel/{id}', [\App\Http\Controllers\Admin\VerificationController::class, 'show'])->name('bengkel.show');
        Route::post('/bengkel/{id}/approve', [\App\Http\Controllers\Admin\VerificationController::class, 'approve'])->name('bengkel.approve');
        Route::post('/bengkel/{id}/reject', [\App\Http\Controllers\Admin\VerificationController::class, 'reject'])->name('bengkel.reject');
        Route::get('/bengkel/{id}/document/{type}', [\App\Http\Controllers\Admin\VerificationController::class, 'showDocument'])->name('bengkel.document');


        // Modul A04: Transaksi & Rekonsiliasi Finansial
        Route::get('/transaksi', [\App\Http\Controllers\Admin\TransactionController::class, 'index'])->name('transaksi.index');

        // Modul A05: Detail Order & Timeline
        Route::get('/orders/{id}', [\App\Http\Controllers\Admin\OrderController::class, 'show'])->name('orders.show');
    });
});
