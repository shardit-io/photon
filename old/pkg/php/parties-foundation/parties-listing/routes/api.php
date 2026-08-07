<?php

use Illuminate\Support\Facades\Route;

Route::prefix('party-listings/v1')->group(function () {
    Route::get('/', [Init\Parties\Listing\Http\PartyListingsController::class, 'index']);
});
