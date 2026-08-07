<?php

use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Models\CatalogItem;

it('registers public catalog routes', function () {
    expect(route('commerce.catalog.items.index', [], false))->toBe('/api/commerce/catalog/items');
    expect(route('commerce.catalog.items.show', ['catalogItem' => 'demo-item'], false))->toBe('/api/commerce/catalog/items/demo-item');
});

it('lists only active catalog items over the public api', function () {
    $publicId = createCatalogProduct(catalogProductPayload([
        'sku' => 'PUBLIC-ITEM-001',
        'name' => 'Public Item',
        'slug' => 'public-item',
    ]));
    publishCatalogProduct($publicId, 1);

    createCatalogProduct(catalogProductPayload([
        'sku' => 'DRAFT-ITEM-001',
        'name' => 'Draft Item',
        'slug' => 'draft-item',
        'status' => 'draft',
    ]));

    $this->getJson('/api/commerce/catalog/items')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'public-item')
        ->assertJsonPath('data.0.status', CatalogItemStatus::ACTIVE->value)
        ->assertJsonPath('data.0.public_price_amount', 1000)
        ->assertJsonMissingPath('data.0.base_price_amount')
        ->assertJsonMissingPath('data.0.manual_price_amount')
        ->assertJsonMissingPath('data.0.pricing_source')
        ->assertJsonMissingPath('data.0.meta');

    $this->getJson('/api/commerce/catalog/items/draft-item')
        ->assertNotFound();
});

it('searches public catalog items by name, sku and description', function () {
    $consultId = createCatalogProduct(catalogProductPayload([
        'sku' => 'CONSULT-001',
        'name' => 'Demo Consultation',
        'slug' => 'demo-consultation',
        'description' => 'Implementation review session',
    ]));
    publishCatalogProduct($consultId, 1);

    $serverId = createCatalogProduct(catalogProductPayload([
        'sku' => 'SERVER-001',
        'name' => 'Rack Server',
        'slug' => 'rack-server',
        'description' => 'Hardware product',
    ]));
    publishCatalogProduct($serverId, 1);

    $this->getJson('/api/commerce/catalog/items?search=cons')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'demo-consultation');
});
