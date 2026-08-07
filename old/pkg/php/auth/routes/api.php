<?php

use Illuminate\Support\Facades\Route;
use Init\Auth\Features\Authorized\AuthorizedController;
use Init\Auth\Features\Credentials\CredentialsController;
use Init\Auth\Features\Google\GoogleController;
use Init\Auth\Helpers\AuthHelper;

Route::prefix('auth/v1')->group(function () {
    /**
     * Public Credentials
     */
    Route::post('login', [CredentialsController::class, 'login'])
        ->name('api.login')
        ->middleware(AuthHelper::featureMiddleware('credentials.login'));
    Route::post('register', [CredentialsController::class, 'register'])->name('api.register');
    
    /**
     * Google
     */
    Route::prefix('google')->group(function () {
        Route::get('redirect', [GoogleController::class, 'redirect'])
            ->name('api.google.redirect')
            ->middleware(AuthHelper::featureMiddleware('google.login'));
        Route::get('callback', [GoogleController::class, 'callback'])
            ->name('api.google.callback');
        Route::post('callback-code', [GoogleController::class, 'exchangeCallbackCode'])
            ->name('api.google.callback-code');
    });

    /**
     * Public Actions
     */
    Route::post('restore-send', [CredentialsController::class, 'restoreSend'])->name('api.restore-send');
    Route::post('restore-password', [CredentialsController::class, 'restorePassword'])->name('api.restore-password');

    Route::middleware('auth:sanctum')->group(function () {
        /**
         * Private Actions
         */
        Route::get('me', [AuthorizedController::class, 'me'])->name('api.me');
        Route::post('complete-role', [AuthorizedController::class, 'completeRole'])->name('api.complete-role');
        Route::post('logout', [AuthorizedController::class, 'logout'])->name('api.logout');
        Route::post('logout-all', [AuthorizedController::class, 'logoutAll'])->name('api.logout-all');
    });
});
