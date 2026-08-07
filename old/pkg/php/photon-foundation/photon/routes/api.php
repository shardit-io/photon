<?php

use Illuminate\Support\Facades\Route;
use Init\Photon\Http\Controllers\CreatePhotonPageController;
use Init\Photon\Http\Controllers\ListPhotonIntegrationsController;
use Init\Photon\Http\Controllers\ListPhotonPagesController;
use Init\Photon\Http\Controllers\ResolvePhotonPageController;
use Init\Photon\Http\Controllers\SavePhotonDocumentController;
use Init\Photon\Http\Controllers\SavePhotonPageController;
use Init\Photon\Http\Controllers\SearchPhotonPagesController;
use Init\Photon\Http\Controllers\ShowPhotonDocumentController;
use Init\Photon\Http\Controllers\UpdatePhotonPagePresenceController;
use Init\Photon\Http\Controllers\VersionedState\ExecuteVersionedStateCommandController;
use Init\Photon\Http\Controllers\VersionedState\ListVersionedStateHistoryController;
use Init\Photon\Http\Controllers\VersionedState\ListVersionedStateOperationsController;
use Init\Photon\Http\Controllers\VersionedState\ListVersionedStateReleaseContentsController;
use Init\Photon\Http\Controllers\VersionedState\ListVersionedStateReleasesController;
use Init\Photon\Http\Controllers\VersionedState\ManageVersionedStateReleaseController;
use Init\Photon\Http\Controllers\VersionedState\PreviewVersionedStateController;
use Init\Photon\Http\Controllers\VersionedState\RestoreVersionedStateController;
use Init\Photon\Http\Controllers\VersionedState\ShowVersionedStateStaleDraftController;

Route::get('/integrations', ListPhotonIntegrationsController::class);
Route::get('/pages', ListPhotonPagesController::class);
Route::get('/pages/resolve', ResolvePhotonPageController::class);
Route::get('/search', SearchPhotonPagesController::class);
Route::get('/documents/{document}', ShowPhotonDocumentController::class);

Route::middleware((array) config('photon.manage_middleware', ['auth:sanctum']))
    ->group(function (): void {
        Route::put('/documents/{document}', SavePhotonDocumentController::class);
        Route::post('/pages', CreatePhotonPageController::class);
        Route::put('/pages/{page}', SavePhotonPageController::class);
        Route::post('/pages/{page}/presence', UpdatePhotonPagePresenceController::class);
        Route::get('/versioned-state/history', ListVersionedStateHistoryController::class);
        Route::get('/versioned-state/preview', PreviewVersionedStateController::class);
        Route::post('/versioned-state/commands', ExecuteVersionedStateCommandController::class);
        Route::post('/versioned-state/restore', RestoreVersionedStateController::class);
        Route::get('/versioned-state/releases', ListVersionedStateReleasesController::class);
        Route::post('/versioned-state/releases', [ManageVersionedStateReleaseController::class, 'create']);
        Route::patch('/versioned-state/releases/{release}', [ManageVersionedStateReleaseController::class, 'update']);
        Route::get('/versioned-state/releases/{release}/contents', ListVersionedStateReleaseContentsController::class);
        Route::post('/versioned-state/releases/{release}/schedule', [ManageVersionedStateReleaseController::class, 'schedule']);
        Route::post('/versioned-state/releases/{release}/publish', [ManageVersionedStateReleaseController::class, 'publish']);
        Route::post('/versioned-state/releases/{release}/cancel', [ManageVersionedStateReleaseController::class, 'cancel']);
        Route::delete('/versioned-state/releases/{release}/contents/{aggregateType}/{aggregateId}', [ManageVersionedStateReleaseController::class, 'removeContent']);
        Route::get('/versioned-state/operations', ListVersionedStateOperationsController::class);
        Route::get('/versioned-state/stale-draft', ShowVersionedStateStaleDraftController::class);
    });
