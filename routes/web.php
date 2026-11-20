<?php

use App\Http\Controllers\Admin\AdminAuthController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\DeepLinkController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => view('welcome'));

Route::prefix('company')->name('company.')->group(function (): void {
    Route::get('/', fn () => redirect()->route('company.login'));
    Route::get('/login', fn () => view('company.app'))->name('login');
    Route::get('/{company}/{path?}', fn () => view('company.app'))
        ->where('company', '[A-Za-z0-9][A-Za-z0-9_-]*')
        ->where('path', '.*')
        ->name('workspace');
});


Route::prefix('owner')->name('owner.')->group(function (): void {
    Route::get('/', fn () => view('owner.app'))->name('dashboard');
    Route::get('/{path}', fn () => view('owner.app'))
        ->where('path', '.*')
        ->name('app');
});

Route::get('/a/{id}', [DeepLinkController::class, 'property'])
    ->whereNumber('id')
    ->name('deep-link.property');

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/login', [AdminAuthController::class, 'create'])->name('login');
    Route::post('/session', [AdminAuthController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('session.store');

    Route::middleware('admin.web')->group(function (): void {
        Route::post('/session/token', [AdminAuthController::class, 'refreshToken'])
            ->middleware('throttle:10,1')
            ->name('session.token');
        Route::post('/session/logout', [AdminAuthController::class, 'destroy'])->name('session.destroy');
        Route::get('/session/me', [AdminAuthController::class, 'show'])->name('session.me');
        Route::get('/data/overview', [AdminDashboardController::class, 'overview'])->name('data.overview');

        Route::get('/{path?}', fn () => view('admin.app'))
            ->where('path', '.*')
            ->name('dashboard');
    });
});
