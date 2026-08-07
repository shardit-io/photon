<?php

use Illuminate\Support\Facades\Route;
use Init\Photon\Pages\Http\Studio\DocumentStudioController;

Route::get('pages/{document}/state', [DocumentStudioController::class, 'state'])->name('pages.state');
Route::post('pages/{document}/draft', [DocumentStudioController::class, 'saveDraft'])->name('pages.draft.save');
Route::post('pages/{document}/publish', [DocumentStudioController::class, 'publish'])->name('pages.publish');
Route::delete('pages/{document}/draft', [DocumentStudioController::class, 'discardDraft'])->name('pages.draft.discard');
Route::get('pages/{document}/conflict', [DocumentStudioController::class, 'conflict'])->name('pages.conflict');
Route::post('pages/{document}/conflict/resolve', [DocumentStudioController::class, 'resolveConflict'])->name('pages.conflict.resolve');
