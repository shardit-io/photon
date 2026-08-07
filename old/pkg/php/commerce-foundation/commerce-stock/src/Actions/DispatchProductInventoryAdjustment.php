<?php

declare(strict_types=1);

namespace Init\Commerce\Stock\Actions;

use Init\Commerce\Catalog\Commands\AdjustProductInventory;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Stock\Models\Warehouse;
use Init\Photon\VersionedState\CommandBus;

final class DispatchProductInventoryAdjustment
{
    public function __construct(
        private readonly CommandBus $commands,
    ) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public function execute(
        CatalogItem|string $catalogItem,
        Warehouse|string $warehouse,
        int $quantityDelta,
        ?string $note = null,
        array $meta = [],
    ): void {
        $catalogItem = $catalogItem instanceof CatalogItem ? $catalogItem : CatalogItem::query()->findOrFail($catalogItem);
        $warehouse = $warehouse instanceof Warehouse ? $warehouse : Warehouse::query()->findOrFail($warehouse);

        $this->commands->dispatch(new AdjustProductInventory(
            aggregateId: (string) $catalogItem->getKey(),
            warehouseId: (string) $warehouse->getKey(),
            quantityDelta: $quantityDelta,
            note: $note,
            meta: $meta,
            expectedAggregateVersion: $this->expectedAggregateVersion($catalogItem),
        ));
    }

    private function expectedAggregateVersion(CatalogItem $catalogItem): int
    {
        return max(
            (int) ($catalogItem->draft_aggregate_version ?? 0),
            (int) ($catalogItem->current_aggregate_version ?? 0),
            (int) ($catalogItem->version ?? 0),
        );
    }
}
