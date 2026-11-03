<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\PasswordResetOtpController;
use App\Http\Controllers\Api\V1\ProfileController;
use App\Http\Controllers\Api\V1\StudentVerificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::prefix('auth')->name('auth.')->controller(AuthController::class)->group(function (): void {
        Route::post('/register', 'register')
            ->middleware('throttle:5,1')
            ->name('register');

        Route::post('/login', 'login')
            ->middleware('throttle:5,1')
            ->name('login');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('/logout', 'logout')->name('logout');
            Route::get('/me', 'me')->name('me');
        });
    });

    Route::prefix('auth/password')->name('auth.password.')->controller(PasswordResetOtpController::class)->group(function (): void {
        Route::post('/forgot', 'forgot')
            ->middleware('throttle:5,1')
            ->name('forgot');

        Route::post('/verify-otp', 'verify')
            ->middleware('throttle:10,1')
            ->name('verify-otp');

        Route::post('/reset', 'reset')
            ->middleware('throttle:5,1')
            ->name('reset');
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

        Route::post('/profile/verification-document', [StudentVerificationController::class, 'store'])
            ->middleware('throttle:5,1')
            ->name('profile.verification-document.store');
    });
});
