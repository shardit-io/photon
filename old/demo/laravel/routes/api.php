<?php

declare(strict_types=1);

use App\Http\Controllers\Api\ProfileBranchController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('profile-branches', ProfileBranchController::class)->only(['index', 'show']);
});
