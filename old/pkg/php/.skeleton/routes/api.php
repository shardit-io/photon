<?php

use Illuminate\Support\Facades\Route;

Route::get('/skeleton/test', function () {
    return response()->json(['message' => 'Hello, World!']);
});
