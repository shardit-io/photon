<?php

use Illuminate\Support\Facades\Route;

Route::get('/parties/test', function () {
    return response()->json(['message' => 'Hello, World!']);
});
