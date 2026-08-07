<?php

use Illuminate\Support\Facades\Route;
use Init\Photon\Profiles\Http\Controllers\ActivateWebsiteProfileController;
use Init\Photon\Profiles\Http\Controllers\ApplyWebsiteProfileMergeController;
use Init\Photon\Profiles\Http\Controllers\AttachProfileRevisionToReleaseController;
use Init\Photon\Profiles\Http\Controllers\CreateWebsiteProfileBranchController;
use Init\Photon\Profiles\Http\Controllers\CreateWebsiteProfileController;
use Init\Photon\Profiles\Http\Controllers\PreviewWebsiteProfileMergeController;
use Init\Photon\Profiles\Http\Controllers\ProfileTemplates\ListColorSchemesController;
use Init\Photon\Profiles\Http\Controllers\ProfileTemplates\ListDesignPresetsController;
use Init\Photon\Profiles\Http\Controllers\ProfileTemplates\ListProfileTemplatesController;
use Init\Photon\Profiles\Http\Controllers\ProfileTemplates\ListTemplateFamiliesController;
use Init\Photon\Profiles\Http\Controllers\ProfileTemplates\ShowProfileTemplateController;
use Init\Photon\Profiles\Http\Controllers\ResolveWebsiteProfileWorkspaceController;
use Init\Photon\Profiles\Http\Controllers\UpdateWebsiteProfileMainLockController;

Route::get('/profile-templates', ListProfileTemplatesController::class);
Route::get('/profile-templates/{slug}', ShowProfileTemplateController::class);
Route::get('/template-families', ListTemplateFamiliesController::class);
Route::get('/color-schemes', ListColorSchemesController::class);
Route::get('/design-presets', ListDesignPresetsController::class);

Route::middleware((array) config('photon.profiles_manage_middleware', ['auth:sanctum']))
    ->group(function (): void {
        Route::get('/workspace', ResolveWebsiteProfileWorkspaceController::class);
        Route::post('/profiles', CreateWebsiteProfileController::class);
        Route::post('/profiles/{profile}/activate', ActivateWebsiteProfileController::class);
        Route::put('/profiles/{profile}/main-lock', UpdateWebsiteProfileMainLockController::class);
        Route::post('/profiles/{profile}/branches', CreateWebsiteProfileBranchController::class);
        Route::post('/profiles/{profile}/merge-preview', PreviewWebsiteProfileMergeController::class);
        Route::post('/profiles/{profile}/merge', ApplyWebsiteProfileMergeController::class);
        Route::post('/releases/{release}/profile-revision', AttachProfileRevisionToReleaseController::class);
    });
