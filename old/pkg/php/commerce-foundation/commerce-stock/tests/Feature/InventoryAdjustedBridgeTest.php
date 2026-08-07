<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Commands\AdjustProductInventory;
use Init\Commerce\Catalog\Commands\CreateProduct;
use Init\Commerce\Catalog\Commands\PublishProduct;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Stock\Actions\DispatchProductInventoryAdjustment;
use Init\Commerce\Stock\Models\StockLevel;
use Init\Commerce\Stock\Models\StockMovement;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\CommandBus;

function createPublishedTrackedCatalogItem(array $overrides = []): CatalogItem
{
    $productId = (string) Str::uuid7();

    withCatalogMutationAccess(function () use ($productId, $overrides): void {
        app(CommandBus::class)->dispatch(new CreateProduct(
            aggregateId: $productId,
            payload: [
                'type' => 'product',
                'status' => 'active',
                'sku' => 'ITEM-'.Str::upper(Str::random(8)),
                'name' => 'Bridge Product',
                'slug' => 'bridge-product-'.Str::lower(Str::random(8)),
                'description' => null,
                'base_price_amount' => 1000,
                'currency' => 'KZT',
                'manual_price_amount' => null,
                'effective_price_amount' => 1000,
                'pricing_source' => 'base',
                'inventory_mode' => 'tracked',
                'service_duration_minutes' => null,
                'meta' => [],
                ...$overrides,
            ],
            expectedAggregateVersion: 0,
        ));

        app(CommandBus::class)->dispatch(new PublishProduct(
            aggregateId: $productId,
            expectedAggregateVersion: 1,
        ));
    });

    return CatalogItem::query()->findOrFail($productId);
}

it('routes stock admin adjustments through the product inventory command flow', function (): void {
    $item = createPublishedTrackedCatalogItem();
    $warehouse = createWarehouse();

    withCatalogMutationAccess(fn () => app(DispatchProductInventoryAdjustment::class)->execute(
        catalogItem: $item,
        warehouse: $warehouse,
        quantityDelta: 5,
        note: 'Cycle count receipt',
        meta: ['source' => 'stock-ui'],
    ));

    $level = StockLevel::query()
        ->where('warehouse_id', $warehouse->getKey())
        ->where('catalog_item_id', $item->getKey())
        ->first();
    $movement = StockMovement::query()
        ->where('warehouse_id', $warehouse->getKey())
        ->where('catalog_item_id', $item->getKey())
        ->latest('created_at')
        ->first();

    expect($level)
        ->not->toBeNull()
        ->and($level->on_hand_quantity)->toBe(5)
        ->and($level->available_quantity)->toBe(5);
    expect($movement)
        ->not->toBeNull()
        ->and($movement->on_hand_delta)->toBe(5)
        ->and($movement->note)->toBe('Cycle count receipt')
        ->and($movement->meta['source'] ?? null)->toBe('stock-ui');
    expect(DB::table('photon_events')
        ->where('aggregate_type', 'catalog_item')
        ->where('aggregate_id', $item->getKey())
        ->where('event_type', \Init\Commerce\Catalog\Events\InventoryAdjusted::class)
        ->count())->toBe(1);
});

it('rolls back the appended inventory event when the stock ledger rejects the movement', function (): void {
    $item = createPublishedTrackedCatalogItem();
    $warehouse = createWarehouse();

    expect(fn () => withCatalogMutationAccess(fn () => app(CommandBus::class)->dispatch(new AdjustProductInventory(
        aggregateId: (string) $item->getKey(),
        warehouseId: (string) $warehouse->getKey(),
        quantityDelta: -2,
        note: 'Negative balance probe',
        expectedAggregateVersion: (int) $item->current_aggregate_version,
    ))))->toThrow(RuntimeException::class, 'Stock movement would produce a negative balance.');

    expect(DB::table('photon_events')
        ->where('aggregate_type', 'catalog_item')
        ->where('aggregate_id', $item->getKey())
        ->where('event_type', \Init\Commerce\Catalog\Events\InventoryAdjusted::class)
        ->count())->toBe(0)
        ->and(StockLevel::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('requires catalog mutation access before appending inventory events', function (): void {
    $item = createPublishedTrackedCatalogItem();
    $warehouse = createWarehouse();

    app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
    {
        public function authorize(string $documentKey): string
        {
            throw new AuthorizationException(sprintf('Denied [%s].', $documentKey));
        }
    });

    expect(fn () => app(DispatchProductInventoryAdjustment::class)->execute(
        catalogItem: $item,
        warehouse: $warehouse,
        quantityDelta: 1,
        note: 'Denied adjustment',
    ))->toThrow(AuthorizationException::class, 'You are not allowed to manage catalog items.');

    expect(DB::table('photon_events')
        ->where('aggregate_type', 'catalog_item')
        ->where('aggregate_id', $item->getKey())
        ->where('event_type', \Init\Commerce\Catalog\Events\InventoryAdjusted::class)
        ->count())->toBe(0)
        ->and(StockLevel::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});
