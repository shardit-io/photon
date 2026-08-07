<?php

declare(strict_types=1);

namespace Init\Commerce\Stock\Projectors;

use Init\Commerce\Catalog\Events\InventoryAdjusted;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Stock\Actions\RecordStockMovement;
use Init\Commerce\Stock\Enums\StockMovementType;
use Init\Commerce\Stock\Models\Warehouse;
use Init\Photon\VersionedState\Projector;

final class InventoryAdjustedProjector extends Projector
{
    public function __construct(
        private readonly RecordStockMovement $movements,
    ) {}

    protected function applyInventoryAdjusted(InventoryAdjusted $event): void
    {
        if ($this->isReplaying()) {
            return;
        }

        $catalogItem = CatalogItem::query()->findOrFail($event->productId);
        $warehouse = Warehouse::query()->findOrFail($event->warehouseId);

        $this->movements->execute(
            catalogItem: $catalogItem,
            warehouse: $warehouse,
            type: StockMovementType::ADJUSTMENT,
            onHandDelta: $event->quantityDelta,
            allocatedDelta: 0,
            note: $event->note,
            referenceType: InventoryAdjusted::class,
            referenceId: $event->eventId,
            meta: [
                ...$event->meta,
                'inventory_event_id' => $event->eventId,
                'inventory_actor' => $event->metadata->actor,
            ],
        );
    }
}
