<?php

use Illuminate\Support\Str;
use Init\Commerce\Catalog\Enums\CatalogInventoryMode;
use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Photon\VersionedState\ProjectorContext;

function createAppCatalogSearchItem(array $attributes = []): CatalogItem
{
    return app(ProjectorContext::class)->applying(fn () => CatalogItem::query()->create([
        'id' => (string) Str::uuid(),
        'type' => CatalogItemType::PRODUCT,
        'status' => CatalogItemStatus::ACTIVE,
        'sku' => 'ITEM-'.Str::upper(Str::random(8)),
        'name' => 'Commerce Item',
        'slug' => 'commerce-item-'.Str::lower(Str::random(8)),
        'base_price_amount' => 1000,
        'currency' => 'KZT',
        'inventory_mode' => CatalogInventoryMode::TRACKED,
        'current_payload' => [],
        ...$attributes,
    ]));
}

it('searches public commerce catalog items', function (): void {
    createAppCatalogSearchItem([
        'sku' => 'CONSULT-001',
        'name' => 'Demo Consultation',
        'slug' => 'demo-consultation',
        'description' => 'Implementation review session',
    ]);

    createAppCatalogSearchItem([
        'sku' => 'SERVER-001',
        'name' => 'Rack Server',
        'slug' => 'rack-server',
        'description' => 'Hardware product',
    ]);

    $this->getJson('/api/commerce/catalog/items?search=cons')
        ->assertSuccessful()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.slug', 'demo-consultation');
});
