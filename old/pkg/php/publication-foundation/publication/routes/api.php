<?php

use Illuminate\Support\Facades\Route;
use Init\Publication\Http\PublicationsController;

Route::prefix(config('publication.public_api.prefix', 'publications/v1'))->group(function (): void {
    Route::get('entities', [PublicationsController::class, 'entities'])->name('entities.index');
    Route::get('publications', [PublicationsController::class, 'index'])->name('publications.index');
    Route::get('publications/{entity}/{slug}', [PublicationsController::class, 'show'])->name('publications.show');
});
