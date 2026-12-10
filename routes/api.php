<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes - MOGOKIN
|--------------------------------------------------------------------------
|
| Base URL: /api
| Header: Accept: application/json
|
*/

// Health Check / Sambutan API (Bisa dibuka langsung di browser)
Route::get('/', function () {
    return response()->json([
        'success' => true,
        'message' => 'MOGOKIN API is running successfully!',
        'version' => '1.6.28',
        'server_time' => now()->toIso8601String(),
    ]);
})->middleware('throttle:api');

// Public Authentication Routes
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:api-register');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:api-login');

// OTP Authentication Routes
Route::post('/otp/request', [AuthController::class, 'requestOtp'])->middleware('throttle:api-otp-request');
Route::post('/otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:api-otp-verify');

// Password Reset Routes (Lupa Sandi via OTP Email)
Route::prefix('auth')->group(function () {
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:api-forgot-password');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:api-reset-password');
});

// Master Data: Problem Types (termasuk 'lainnya' sesuai revisi PBL)
Route::get('/problem-types', function () {
    return response()->json([
        'success' => true,
        'message' => 'Daftar jenis masalah mogok',
        'data' => [
            ['key' => 'ban_bocor', 'label' => 'Ban Bocor / Kempes', 'description' => 'Kerusakan atau kebocoran pada ban motor'],
            ['key' => 'aki_mati', 'label' => 'Aki Mati / Drop', 'description' => 'Kelistrikan mati atau motor tidak dapat distarter'],
            ['key' => 'mesin_mogok', 'label' => 'Mesin Mogok', 'description' => 'Mesin mendadak mati total atau tidak bisa hidup'],
            ['key' => 'overheat', 'label' => 'Mesin Overheat', 'description' => 'Suhu mesin terlalu panas dan mengeluarkan asap/bau'],
            ['key' => 'lainnya', 'label' => 'Masalah Lainnya', 'description' => 'Kendala mekanis atau kelistrikan lainnya di luar kategori utama'],
        ],
    ]);
})->middleware('throttle:api');

// Master Data: Daftar Bengkel Mitra Terverifikasi (dibuka tanpa login)
Route::get('/mitra', [\App\Http\Controllers\Api\MitraPublicController::class, 'index'])->middleware('throttle:api');

// Konfigurasi & Estimator Tarif Panggilan Otomatis Berbasis Jarak (model Gojek/ShopeeFood, flat 24 jam)
Route::get('/pricing', function (\Illuminate\Http\Request $request) {
    $config = \App\Services\CallFeePricingService::getConfig();
    $distanceParam = $request->query('distance_km');
    $estimate = null;

    if ($distanceParam !== null && is_numeric($distanceParam)) {
        $estimate = \App\Services\CallFeePricingService::calculateForDistance((float) $distanceParam, $config);
    } elseif ($request->filled(['lat', 'lng', 'mitra_lat', 'mitra_lng'])) {
        $estimate = \App\Services\CallFeePricingService::calculateFromCoords(
            (float) $request->query('mitra_lat'),
            (float) $request->query('mitra_lng'),
            (float) $request->query('lat'),
            (float) $request->query('lng'),
            $config
        );
    }

    return response()->json([
        'success' => true,
        'message' => 'Konfigurasi tarif panggilan otomatis berbasis jarak.',
        'data' => $config,
        'estimate' => $estimate,
    ]);
})->middleware('throttle:api');

// Pembaruan Otomatis Aplikasi Mobile (Cek Versi & Unduh APK Resmi)
Route::get('/app-version', [\App\Http\Controllers\Api\AppVersionController::class, 'show'])->middleware('throttle:60,1');
Route::get('/app-version/apk', [\App\Http\Controllers\Api\AppVersionController::class, 'downloadApk'])->middleware('throttle:20,1');

// Protected Routes (Bearer Token Sanctum)
Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::prefix('mitra')->group(function () {
        Route::get('/commissions', [\App\Http\Controllers\Api\MitraCommissionController::class, 'index']);
        Route::post('/commissions/{id}/proof', [\App\Http\Controllers\Api\MitraCommissionController::class, 'uploadProof'])
            ->whereNumber('id')
            ->middleware('throttle:api-upload');
    });

    Route::middleware('active')->group(function () {
        Route::get('/profile', [AuthController::class, 'profile']);
        Route::put('/profile', [AuthController::class, 'updateProfile']);
        Route::post('/profile', [AuthController::class, 'updateProfile']);
        Route::patch('/fcm-token', [AuthController::class, 'updateFcmToken']);

        // Manajemen Kendaraan Pengguna (Revisi #3 & #4)
        Route::apiResource('/vehicles', \App\Http\Controllers\Api\VehicleController::class);

        // Alur Pesanan Servis Darurat
        Route::apiResource('/service-requests', \App\Http\Controllers\Api\ServiceRequestController::class)->only(['index', 'store', 'show']);
        Route::post('/service-requests/{id}/cancel', [\App\Http\Controllers\Api\ServiceRequestController::class, 'cancel']);
        Route::post('/service-requests/{id}/payment', [\App\Http\Controllers\Api\ServiceRequestController::class, 'storePayment'])->middleware('throttle:api-upload');
        Route::post('/service-requests/{id}/review', [\App\Http\Controllers\Api\ServiceRequestController::class, 'storeReview']);
        Route::put('/service-requests/{id}/review', [\App\Http\Controllers\Api\ServiceRequestController::class, 'updateReview']);

        // Chat 2 Arah Pengendara <-> Montir
        Route::get('/messages', [\App\Http\Controllers\Api\MessageController::class, 'conversations']);
        Route::get('/service-requests/{id}/messages', [\App\Http\Controllers\Api\MessageController::class, 'indexByOrder']);
        Route::post('/service-requests/{id}/messages', [\App\Http\Controllers\Api\MessageController::class, 'store']);

        // Pusat Notifikasi Pengendara
        Route::get('/notifications', [\App\Http\Controllers\Api\UserNotificationController::class, 'index']);
        Route::patch('/notifications/read', [\App\Http\Controllers\Api\UserNotificationController::class, 'markRead']);
        Route::patch('/notifications/read-all', [\App\Http\Controllers\Api\UserNotificationController::class, 'markAllRead']);
        Route::patch('/notifications/{id}/read', [\App\Http\Controllers\Api\UserNotificationController::class, 'markRead']);

        // Modul Mitra (Profil, Rekening, Operasional, Dokumen, Status Siaga, Pesanan, Pendapatan)
        Route::prefix('mitra')->group(function () {
            Route::put('/bank-account', [\App\Http\Controllers\Api\MitraProfileController::class, 'updateBankAccount']);
            Route::put('/operating-hours', [\App\Http\Controllers\Api\MitraProfileController::class, 'updateOperatingHours']);
            Route::post('/qris', [\App\Http\Controllers\Api\MitraProfileController::class, 'uploadQris'])->middleware('throttle:api-upload');
            Route::delete('/qris', [\App\Http\Controllers\Api\MitraProfileController::class, 'deleteQris']);
            Route::get('/documents', [\App\Http\Controllers\Api\MitraDocumentController::class, 'index']);
            Route::get('/documents/{type}', [\App\Http\Controllers\Api\MitraDocumentController::class, 'show']);
            Route::post('/documents', [\App\Http\Controllers\Api\MitraDocumentController::class, 'upload'])->middleware('throttle:api-upload');
            Route::patch('/status', [\App\Http\Controllers\Api\MitraStatusController::class, 'updateStatus']);
            Route::patch('/location', [\App\Http\Controllers\Api\MitraStatusController::class, 'updateLocation']);
            Route::get('/earnings', [\App\Http\Controllers\Api\MitraOrderController::class, 'earnings']);
            Route::get('/notifications', [\App\Http\Controllers\Api\MitraNotificationController::class, 'index']);
            Route::patch('/notifications/read', [\App\Http\Controllers\Api\MitraNotificationController::class, 'markRead']);

            Route::prefix('orders')->group(function () {
                Route::get('/active', [\App\Http\Controllers\Api\MitraOrderController::class, 'active']);
                Route::get('/nearby', [\App\Http\Controllers\Api\MitraOrderController::class, 'nearby']);
                Route::post('/{id}/accept', [\App\Http\Controllers\Api\MitraOrderController::class, 'accept']);
                Route::post('/{id}/decline', [\App\Http\Controllers\Api\MitraOrderController::class, 'decline']);
                Route::patch('/{id}/status', [\App\Http\Controllers\Api\MitraOrderController::class, 'updateStatus']);
                Route::post('/{id}/inspection', [\App\Http\Controllers\Api\MitraOrderController::class, 'storeInspection'])->middleware('throttle:api-upload');
                Route::post('/{id}/confirm-payment', [\App\Http\Controllers\Api\MitraOrderController::class, 'confirmPayment']);
            });
        });

        // Admin Sebaran Montir (Polling JSON 30 Detik)
        Route::get('/admin/montir-sebaran', [\App\Http\Controllers\Admin\OverviewController::class, 'montirSebaran'])->middleware('admin');
    });
});
