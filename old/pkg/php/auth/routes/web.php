<?php

use Illuminate\Support\Facades\Route;

if (config('init-auth.debug.web_routes_enabled')) {
    Route::prefix('auth/v1')->group(function () {
        Route::view('login', 'auth::dev.login')->name('auth.dev.login');
        Route::view('register', 'auth::dev.register')->name('auth.dev.register');
        Route::view('dashboard', 'auth::dev.dashboard')->name('auth.dev.dashboard');
    });
}
