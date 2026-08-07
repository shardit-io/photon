<?php

use Illuminate\Support\Facades\Route;
use Init\Commerce\Catalog\Http\CatalogItemsController;

Route::get('/catalog/items', [CatalogItemsController::class, 'index'])
    ->name('commerce.catalog.items.index');

Route::get('/catalog/items/{catalogItem:slug}', [CatalogItemsController::class, 'show'])
    ->name('commerce.catalog.items.show');
