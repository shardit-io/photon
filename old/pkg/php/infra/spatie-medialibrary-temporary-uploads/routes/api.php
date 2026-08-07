<?php

use Illuminate\Support\Facades\Route;
use Init\Spatie\MediaLibrary\TemporaryUploads\Http\Controllers\DeleteTemporaryUploadController;
use Init\Spatie\MediaLibrary\TemporaryUploads\Http\Controllers\StoreTemporaryUploadController;

Route::post('/uploads', StoreTemporaryUploadController::class);
Route::delete('/uploads/{temporaryUpload:uuid}', DeleteTemporaryUploadController::class);
