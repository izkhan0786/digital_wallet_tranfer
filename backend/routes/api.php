<?php

use App\Http\Controllers\AdminTransferController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\TransferController;
use App\Http\Controllers\WalletController;
use Illuminate\Support\Facades\Route;

// Public authentication endpoints
Route::get('/captcha', [AuthController::class, 'captcha']);
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

// Customer endpoints
Route::middleware(['jwt.auth', 'role:customer'])->group(function (): void {
    Route::get('/wallet', [WalletController::class, 'show']);
    Route::get('/transfers', [TransferController::class, 'index']);
    Route::post('/transfers', [TransferController::class, 'store'])->middleware('throttle:transfers');
    Route::post('/transfers/{transfer}/cancel', [TransferController::class, 'cancel']);
});

// Admin endpoints (JWT + admin role + IP allowlist bonus)
Route::prefix('admin')
    ->middleware(['jwt.auth', 'role:admin', 'admin.ip'])
    ->group(function (): void {
        Route::get('/transfers/pending', [AdminTransferController::class, 'pending']);
        Route::patch('/transfers/{transfer}/approve', [AdminTransferController::class, 'approve']);
    });
