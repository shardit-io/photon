<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Commands\CreateProduct;
use Init\Commerce\Catalog\Enums\CatalogInventoryMode;
use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Stock\Actions\AdjustStock;
use Init\Commerce\Stock\Enums\StockMovementType;
use Init\Commerce\Stock\Models\StockLevel;
use Init\Commerce\Stock\Models\StockMovement;
use Init\Photon\VersionedState\CommandBus;

function createTrackedCatalogItem(array $attributes = []): CatalogItem
{
    $productId = (string) Str::uuid7();

    withCatalogMutationAccess(fn () => app(CommandBus::class)->dispatch(new CreateProduct(
        aggregateId: $productId,
        payload: [
            'type' => CatalogItemType::PRODUCT->value,
            'status' => CatalogItemStatus::ACTIVE->value,
            'sku' => 'ITEM-'.Str::upper(Str::random(8)),
            'name' => 'Commerce Item',
            'slug' => 'commerce-item-'.Str::lower(Str::random(8)),
            'base_price_amount' => 1000,
            'currency' => 'KZT',
            'inventory_mode' => CatalogInventoryMode::TRACKED->value,
            'manual_price_amount' => null,
            'effective_price_amount' => 1000,
            'pricing_source' => 'base',
            'description' => null,
            'service_duration_minutes' => null,
            'meta' => [],
            ...$attributes,
        ],
        expectedAggregateVersion: 0,
    )));

    return CatalogItem::query()->findOrFail($productId);
}

it('records stock movements and updates the current stock level snapshot', function () {
    $item = createTrackedCatalogItem();
    $warehouse = createWarehouse();

    $movement = app(AdjustStock::class)->execute(
        catalogItem: $item,
        warehouse: $warehouse,
        quantityDelta: 5,
        note: 'Initial receipt',
        referenceType: 'seed',
        referenceId: 'stock-bootstrap',
        meta: ['source' => 'test'],
    );

    expect($movement)
        ->toBeInstanceOf(StockMovement::class)
        ->and($movement->type)->toBe(StockMovementType::ADJUSTMENT)
        ->and($movement->on_hand_delta)->toBe(5)
        ->and($movement->allocated_delta)->toBe(0)
        ->and($movement->on_hand_after)->toBe(5)
        ->and($movement->available_after)->toBe(5)
        ->and($movement->reference_type)->toBe('seed')
        ->and($movement->reference_id)->toBe('stock-bootstrap')
        ->and($movement->meta)->toBe(['source' => 'test']);

    $level = StockLevel::query()
        ->where('warehouse_id', $warehouse->getKey())
        ->where('catalog_item_id', $item->getKey())
        ->first();

    expect($level)
        ->not->toBeNull()
        ->and($level->on_hand_quantity)->toBe(5)
        ->and($level->allocated_quantity)->toBe(0)
        ->and($level->available_quantity)->toBe(5)
        ->and(DB::table('photon_events')
            ->where('aggregate_type', 'catalog_item')
            ->where('aggregate_id', $item->getKey())
            ->count())->toBe(1);
});

it('rejects stock adjustments for untracked catalog items', function () {
    $item = createTrackedCatalogItem([
        'inventory_mode' => CatalogInventoryMode::UNTRACKED->value,
    ]);

    $warehouse = createWarehouse([
        'code' => 'SERVICE',
        'name' => 'Service Warehouse',
    ]);

    expect(fn () => app(AdjustStock::class)->execute(
        catalogItem: $item,
        warehouse: $warehouse,
        quantityDelta: 1,
    ))->toThrow(RuntimeException::class, 'Stock operations are allowed only for tracked catalog items.');
});
