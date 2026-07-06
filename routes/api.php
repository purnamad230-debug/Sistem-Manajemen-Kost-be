<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Api\DashboardPenghuniController;

// =================== 1. ROUTE PUBLIK / TANPA TOKEN ===================

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::get('/rooms', [RoomController::class, 'index']);

// Bebaskan jalur kamar kosong agar bisa dibaca React sebelum login (misal untuk landing page)
Route::get('/admin/rooms/available', [RoomController::class, 'getAvailableRooms']);

// Fallback jika token tidak valid / belum dikirim oleh React
Route::get('/login', function () {
    return response()->json([
        'status' => 'error',
        'message' => 'Unauthenticated. Token tidak ditemukan atau kedaluwarsa.'
    ], 401);
})->name('login');


// =================== 2. ROUTE PROTECTED (SANCTUM) ===================
Route::middleware('auth:sanctum')->group(function () {

    // Ambil data user yang sedang login
    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    Route::post('/logout', [AuthController::class, 'logout']);

    // 🌟 JALUR BERSAMA (Admin & Penghuni Mengakses Resource yang Sama)
    Route::apiResource('complaints', ComplaintController::class);

    Route::post('/announcements', [DashboardController::class, 'storePengumuman']);
    Route::get('/announcements/latest', [DashboardController::class, 'getLatestPengumuman']);

    // 👑 ---------------- A. JALUR AKSES ADMIN ----------------
    Route::prefix('admin')->group(function () {
        // Endpoint untuk React Admin: /api/admin/dashboard
        Route::get('/dashboard', [DashboardController::class, 'getAdminStats']);

        // 🔒 AMAN: Rute Tenants sekarang dilindungi token admin
        Route::get('/tenants', [TenantController::class, 'index']);
        Route::post('/tenants', [TenantController::class, 'store']);

        Route::apiResource('rooms', RoomController::class);
        Route::apiResource('payments', PaymentController::class);
    });

    // 🚪 ---------------- B. JALUR AKSES PENGHUNI ----------------
    // 1. Dashboard Ringkasan Penghuni
    Route::get('/penghuni/dashboard', [DashboardPenghuniController::class, 'index']);

    // 2. Transaksi Pembayaran Penghuni
    Route::post('/penghuni/pembayaran/upload', [PaymentController::class, 'uploadBuktiBayar']);
    Route::get('/penghuni/pembayaran', [PaymentController::class, 'getTenantPayments']);

});
