<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Init\Commerce\Catalog\Commands\AdjustProductInventory;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Stock\Filament\RelationManagers\CatalogItemStockLevelsRelationManager;
use Init\Commerce\Stock\Models\StockLevel;
use Init\Photon\Filament\Concurrency\EventSourcedFormState;
use Init\Photon\Filament\EventSourcedRelationManager;
use Init\Photon\VersionedState\ConcurrencyException;

final class TestCatalogItemStockLevelsRelationManager extends CatalogItemStockLevelsRelationManager
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function createAdjustmentForTest(array $data): Model
    {
        return $this->handleRelationRecordCreation($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateAdjustmentForTest(Model $record, array $data): Model
    {
        return $this->handleRelationRecordUpdate($record, $data);
    }

    public function currentExpectedVersionForTest(): ?int
    {
        return $this->currentExpectedAggregateVersion();
    }
}

it('uses the photon event-sourced relation-manager contract for stock adjustments', function (): void {
    expect(is_subclass_of(CatalogItemStockLevelsRelationManager::class, EventSourcedRelationManager::class))->toBeTrue();
});

it('creates stock adjustments through the relation manager while preserving the parent aggregate version', function (): void {
    $item = createPublishedTrackedCatalogItem();
    $warehouse = createWarehouse();
    $manager = new TestCatalogItemStockLevelsRelationManager;
    $manager->ownerRecord = $item;

    app(EventSourcedFormState::class)->storeExpectedAggregateVersion($manager, $item, (int) $item->version);

    $level = withCatalogMutationAccess(fn (): Model => $manager->createAdjustmentForTest([
        'warehouse_id' => (string) $warehouse->getKey(),
        'quantity_delta' => 5,
        'note' => 'Relation manager create',
    ]));

    expect($level)->toBeInstanceOf(StockLevel::class)
        ->and($level->getAttribute('warehouse_id'))->toBe((string) $warehouse->getKey())
        ->and($level->getAttribute('on_hand_quantity'))->toBe(5)
        ->and($manager->currentExpectedVersionForTest())->toBe(4);
});

it('keeps the original parent expected version on relation-manager edits after a concurrent inventory mutation', function (): void {
    $item = createPublishedTrackedCatalogItem();
    $warehouse = createWarehouse();
    $manager = new TestCatalogItemStockLevelsRelationManager;
    $manager->ownerRecord = $item;

    app(EventSourcedFormState::class)->storeExpectedAggregateVersion($manager, $item, (int) $item->version);

    $level = withCatalogMutationAccess(fn (): Model => $manager->createAdjustmentForTest([
        'warehouse_id' => (string) $warehouse->getKey(),
        'quantity_delta' => 5,
        'note' => 'Initial level',
    ]));

    $freshItem = CatalogItem::query()->findOrFail($item->getKey());

    withCatalogMutationAccess(fn () => app(\Init\Photon\VersionedState\CommandBus::class)->dispatch(new AdjustProductInventory(
        aggregateId: (string) $freshItem->getKey(),
        warehouseId: (string) $warehouse->getKey(),
        quantityDelta: 1,
        note: 'Concurrent adjustment',
        expectedAggregateVersion: (int) $freshItem->current_aggregate_version,
    )));

    expect(fn () => withCatalogMutationAccess(fn () => $manager->updateAdjustmentForTest($level, [
        'quantity_delta' => -1,
        'note' => 'Stale adjustment',
    ])))->toThrow(ConcurrencyException::class);

    expect($manager->currentExpectedVersionForTest())->toBe(4);
});
