<?php

use Illuminate\Support\Facades\Route;
use Init\Seo\Http\Controllers\SeoController;

Route::prefix('seo')->group(function (): void {
    Route::post('/page', [SeoController::class, 'page']);
});
