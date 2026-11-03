<?php

use App\Http\Controllers\Api\V1\AuthController;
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
});
