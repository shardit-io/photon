<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Support\ProductPayload;

function createAppCatalogSearchItem(array $attributes = []): string
{
    $id = (string) Str::uuid7();
    $payload = ProductPayload::normalize([
        'type' => 'product',
        'status' => 'active',
        'sku' => 'ITEM-'.Str::upper(Str::random(8)),
        'name' => 'Commerce Item',
        'slug' => 'commerce-item-'.Str::lower(Str::random(8)),
        'base_price_amount' => 1000,
        'currency' => 'KZT',
        'effective_price_amount' => 1000,
        'pricing_source' => 'base',
        'inventory_mode' => 'tracked',
        ...$attributes,
    ]);

    DB::table('commerce_catalog_items')->insert([
        'id' => $id,
        ...array_replace(
            ProductPayload::projectionAttributes($payload),
            ['meta' => json_encode($payload['meta'], JSON_THROW_ON_ERROR)],
        ),
        'current_payload' => json_encode($payload, JSON_THROW_ON_ERROR),
        'draft_payload' => null,
        'release_payload' => null,
        'current_aggregate_version' => 0,
        'draft_aggregate_version' => null,
        'release_aggregate_version' => null,
        'draft_base_event_id' => null,
        'draft_stale_since' => null,
        'schema_version' => 1,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $id;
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
