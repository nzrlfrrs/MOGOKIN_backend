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
        'version' => '1.0.0',
        'server_time' => now()->toIso8601String(),
    ]);
});

// Public Authentication Routes
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// OTP Authentication Routes
Route::post('/otp/request', [AuthController::class, 'requestOtp']);
Route::post('/otp/verify', [AuthController::class, 'verifyOtp']);

// Protected Routes (Bearer Token Sanctum)
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/profile', [AuthController::class, 'profile']);
    Route::patch('/fcm-token', [AuthController::class, 'updateFcmToken']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Mitra Document Upload & Status Siaga
    Route::post('/mitra/documents', [\App\Http\Controllers\Api\MitraDocumentController::class, 'upload']);
    Route::patch('/mitra/status', [\App\Http\Controllers\Api\MitraStatusController::class, 'updateStatus']);

    // Admin Sebaran Montir (Polling JSON 30 Detik)
    Route::get('/admin/montir-sebaran', [\App\Http\Controllers\Admin\OverviewController::class, 'montirSebaran'])->middleware('admin');
});
