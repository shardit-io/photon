<?php

use Illuminate\Support\Facades\Route;
use Init\Taxonomy\Http\TermsController;

Route::prefix('taxonomies/v1')->group(function () {
    Route::prefix('{code}/terms')->group(function () {
        Route::get('tree', [TermsController::class, 'tree'])->name('taxonomy.terms.tree');
    });
});
