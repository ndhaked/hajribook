<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DevController;
use App\Http\Controllers\Api\PasswordController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\UploadController;
use Illuminate\Support\Facades\Route;

/*
| Mobile app API (API.md). Mounted under /v1; every response uses the { success, data | error } envelope.
| 🔓 = no access token needed.
*/

// ---- Auth (§2) ----
Route::prefix('auth')->group(function () {
    // 🔓
    Route::middleware('throttle:app-public')->group(function () {
        Route::post('signup', [AuthController::class, 'signup']);
        Route::post('signup/verify', [AuthController::class, 'verifySignup']);
        Route::post('otp/resend', [AuthController::class, 'resendOtp']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('refresh', [AuthController::class, 'refresh']);

        Route::post('password/forgot', [PasswordController::class, 'forgot']);
        Route::post('password/forgot/verify', [PasswordController::class, 'verify']);
        Route::post('password/reset', [PasswordController::class, 'reset']);
    });

    Route::middleware('app.auth')->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('me', [AuthController::class, 'me']);
        Route::post('password/change', [PasswordController::class, 'change']);
        Route::post('password/change/otp', [PasswordController::class, 'changeOtp']);
    });
});

// ---- Profile (§3) ----
Route::middleware('app.auth')->group(function () {
    Route::get('me/profile', [ProfileController::class, 'show']);
    Route::patch('me/profile', [ProfileController::class, 'update']);
    Route::post('me/email/change', [ProfileController::class, 'changeEmail']);
    Route::post('me/email/verify', [ProfileController::class, 'verifyEmail']);
    Route::post('me/delete', [ProfileController::class, 'destroy']);

    Route::post('uploads/photo', [UploadController::class, 'photo'])->middleware('throttle:30,60');
});

// ---- QA helpers (§7.1): never in production ----
if (! app()->isProduction() && config('hajri.dev_key')) {
    Route::prefix('dev')->middleware('dev.key')->group(function () {
        Route::get('otp/latest', [DevController::class, 'latestOtp']);
    });
}
