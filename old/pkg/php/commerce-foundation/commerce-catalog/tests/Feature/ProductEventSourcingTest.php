<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Commands\AdjustProductInventory;
use Init\Commerce\Catalog\Commands\CorrectProductEvent;
use Init\Commerce\Catalog\Commands\CreateProduct;
use Init\Commerce\Catalog\Commands\PublishProduct;
use Init\Commerce\Catalog\Commands\SaveProductDraft;
use Init\Commerce\Catalog\Events\PriceChanged;
use Init\Commerce\Catalog\Events\ProductPublished;
use Init\Commerce\Catalog\Events\StatusChanged;
use Init\Commerce\Catalog\Filament\Resources\CatalogItems\CatalogItemResource;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Catalog\Support\ProductEventQuery;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\ProjectionWriteForbiddenException;

it('imports legacy rows once and reprojects them into the read-only catalog projection', function (): void {
    DB::table('commerce_catalog_items')->insert([
        'id' => '00000000-0000-0000-0000-000000000111',
        'type' => 'product',
        'status' => 'active',
        'sku' => 'LEGACY-ITEM-001',
        'name' => 'Legacy Product',
        'slug' => 'legacy-product',
        'description' => 'Imported from the mutable table',
        'base_price_amount' => 1200,
        'currency' => 'KZT',
        'manual_price_amount' => null,
        'effective_price_amount' => 1200,
        'pricing_source' => 'base',
        'inventory_mode' => 'tracked',
        'service_duration_minutes' => null,
        'meta' => json_encode(['legacy' => true], JSON_THROW_ON_ERROR),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->artisan('products:import-legacy')
        ->expectsOutput('Imported 1 legacy catalog items.')
        ->assertExitCode(0);

    $record = CatalogItem::query()->findOrFail('00000000-0000-0000-0000-000000000111');

    expect($record->current_payload['slug'] ?? null)->toBe('legacy-product')
        ->and($record->current_payload['effective_price_amount'] ?? null)->toBe(1200)
        ->and($record->current_aggregate_version)->toBe(0)
        ->and(DB::table(EventStore::TABLE)
            ->where('aggregate_type', 'catalog_item')
            ->where('aggregate_id', '00000000-0000-0000-0000-000000000111')
            ->count())->toBe(1);

    $this->artisan('products:import-legacy')
        ->assertExitCode(1);
});

it('guards projection writes outside projector scope', function (): void {
    expect(fn () => CatalogItem::query()->create([
        'id' => '00000000-0000-0000-0000-000000000112',
        'type' => 'product',
        'status' => 'active',
        'sku' => 'FORBIDDEN-ITEM-001',
        'name' => 'Forbidden',
        'slug' => 'forbidden-item',
        'base_price_amount' => 1000,
        'currency' => 'KZT',
        'pricing_source' => 'base',
        'inventory_mode' => 'tracked',
    ]))->toThrow(ProjectionWriteForbiddenException::class);
});

it('requires catalog mutation access before creating products', function (): void {
    assertCatalogMutationDenied(fn () => app(CommandBus::class)->dispatch(new CreateProduct(
        aggregateId: (string) Str::uuid7(),
        payload: catalogProductPayload([
            'sku' => 'DENIED-ITEM-001',
            'name' => 'Denied Item',
            'slug' => 'denied-item',
        ]),
        expectedAggregateVersion: 0,
    )));
});

it('keeps resource commands event-sourced and supports correcting the published payload', function (): void {
    expect(is_subclass_of(CatalogItemResource::class, EventSourcedResource::class))->toBeTrue();
    expect(CatalogItemResource::commandForCreate(catalogProductPayload(), 'product-1'))->toBeInstanceOf(CreateProduct::class);

    $productId = createCatalogProduct(catalogProductPayload([
        'sku' => 'RESOURCE-ITEM-001',
        'name' => 'Resource Item',
        'slug' => 'resource-item',
    ]));

    publishCatalogProduct($productId, 1);

    $published = CatalogItem::query()->findOrFail($productId);
    $history = app(ProductEventQuery::class)->historyRows($productId);
    $publishEventId = collect($history)
        ->firstWhere('event_type', ProductPublished::class)['event_id'] ?? null;

    expect($published->current_payload['slug'] ?? null)->toBe('resource-item')
        ->and($published->current_aggregate_version)->toBe(4)
        ->and($publishEventId)->toBeString();
    expect(CatalogItemResource::commandForUpdate($published, catalogProductPayload([
        'sku' => 'RESOURCE-ITEM-001',
        'name' => 'Resource Item Updated',
        'slug' => 'resource-item',
        'expected_aggregate_version' => 4,
    ])))->toBeInstanceOf(SaveProductDraft::class);
    expect(fn () => CatalogItemResource::commandForDelete($published))->toThrow(LogicException::class);

    withCatalogMutationAccess(fn () => app(CommandBus::class)->dispatch(new CorrectProductEvent(
        aggregateId: $productId,
        correctedEventId: (string) $publishEventId,
        replacementPayload: catalogProductPayload([
            'sku' => 'RESOURCE-ITEM-001',
            'name' => 'Resource Item Corrected',
            'slug' => 'resource-item',
        ]),
        reason: 'Adjust the first published price snapshot.',
        expectedAggregateVersion: 4,
    )));

    $corrected = CatalogItem::query()->findOrFail($productId);

    expect($corrected->current_payload['name'] ?? null)->toBe('Resource Item Corrected')
        ->and($corrected->effective_price_amount)->toBe(1000)
        ->and($corrected->pricing_source->value)->toBe('base')
        ->and($corrected->current_aggregate_version)->toBe(4);
});

it('treats price and status events as correctable live state changes', function (): void {
    $productId = createCatalogProduct(catalogProductPayload([
        'sku' => 'STATE-ITEM-001',
        'name' => 'Stateful Item',
        'slug' => 'stateful-item',
        'status' => 'active',
    ]));

    publishCatalogProduct($productId, 1);

    $history = app(ProductEventQuery::class)->historyRows($productId);
    $priceEventId = collect($history)->firstWhere('event_type', PriceChanged::class)['event_id'] ?? null;
    $statusEventId = collect($history)->firstWhere('event_type', StatusChanged::class)['event_id'] ?? null;

    expect($priceEventId)->toBeString()
        ->and($statusEventId)->toBeString()
        ->and(collect($history)->firstWhere('event_type', PriceChanged::class)['is_correctable'] ?? false)->toBeTrue()
        ->and(collect($history)->firstWhere('event_type', StatusChanged::class)['is_correctable'] ?? false)->toBeTrue();

    withCatalogMutationAccess(fn () => app(CommandBus::class)->dispatch(new CorrectProductEvent(
        aggregateId: $productId,
        correctedEventId: (string) $priceEventId,
        replacementPayload: catalogProductPayload([
            'sku' => 'STATE-ITEM-001',
            'name' => 'Stateful Item',
            'slug' => 'stateful-item',
            'manual_price_amount' => 2600,
            'status' => 'active',
        ]),
        reason: 'Correct the published price snapshot.',
        expectedAggregateVersion: 4,
    )));

    $record = CatalogItem::query()->findOrFail($productId);

    expect($record->effective_price_amount)->toBe(2600)
        ->and($record->status->value)->toBe('active')
        ->and($record->current_aggregate_version)->toBe(4);

    withCatalogMutationAccess(fn () => app(CommandBus::class)->dispatch(new CorrectProductEvent(
        aggregateId: $productId,
        correctedEventId: (string) $statusEventId,
        replacementPayload: catalogProductPayload([
            'sku' => 'STATE-ITEM-001',
            'name' => 'Stateful Item',
            'slug' => 'stateful-item',
            'manual_price_amount' => 2600,
            'status' => 'archived',
        ]),
        reason: 'Archive the published product.',
        expectedAggregateVersion: 4,
    )));

    $record->refresh();

    expect($record->effective_price_amount)->toBe(2600)
        ->and($record->status->value)->toBe('archived')
        ->and($record->current_aggregate_version)->toBe(4);
});

it('rejects inventory adjustments for missing products', function (): void {
    expect(fn () => withCatalogMutationAccess(fn () => app(CommandBus::class)->dispatch(new AdjustProductInventory(
        aggregateId: '00000000-0000-0000-0000-000000000113',
        warehouseId: '00000000-0000-0000-0000-000000000900',
        quantityDelta: -2,
        note: 'Cycle count correction',
        expectedAggregateVersion: 0,
    ))))->toThrow(LogicException::class);
});
