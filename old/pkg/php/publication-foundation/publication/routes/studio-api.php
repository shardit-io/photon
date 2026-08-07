<?php

use Illuminate\Support\Facades\Route;
use Init\Publication\Http\Studio\PublicationStudioController;

Route::get('publications/{publication}/state', [PublicationStudioController::class, 'state'])->name('publications.state');
Route::post('publications/{publication}/draft', [PublicationStudioController::class, 'saveDraft'])->name('publications.draft.save');
Route::post('publications/{publication}/publish', [PublicationStudioController::class, 'publish'])->name('publications.publish');
Route::delete('publications/{publication}/draft', [PublicationStudioController::class, 'discardDraft'])->name('publications.draft.discard');
Route::get('publications/{publication}/revisions', [PublicationStudioController::class, 'revisions'])->name('publications.revisions');
Route::post('publications/{publication}/revisions/{event}/restore', [PublicationStudioController::class, 'restoreRevision'])->name('publications.revisions.restore');
Route::get('publications/{publication}/conflict', [PublicationStudioController::class, 'conflict'])->name('publications.conflict');
Route::post('publications/{publication}/conflict/resolve', [PublicationStudioController::class, 'resolveConflict'])->name('publications.conflict.resolve');
