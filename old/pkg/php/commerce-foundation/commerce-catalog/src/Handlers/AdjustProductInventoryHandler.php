<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Handlers;

use Init\Commerce\Catalog\Aggregates\Product;
use Init\Commerce\Catalog\Authorization\CatalogMutationGuard;
use Init\Commerce\Catalog\Commands\AdjustProductInventory;
use Init\Commerce\Catalog\Events\InventoryAdjusted;
use Init\Commerce\Catalog\Support\ProductAggregateHydrator;
use Init\Photon\VersionedState\EventStore;

final class AdjustProductInventoryHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly ProductAggregateHydrator $aggregates,
        private readonly CatalogMutationGuard $guard,
    ) {}

    public function handle(AdjustProductInventory $command): void
    {
        $actor = $this->guard->authorize();

        if (! $this->aggregates->load($command->aggregateId)->exists()) {
            throw new \LogicException(sprintf(
                'Cannot adjust inventory for missing catalog item [%s].',
                $command->aggregateId,
            ));
        }

        $this->events->append(
            $this->guard->stampActor(new InventoryAdjusted(
                productId: $command->aggregateId,
                warehouseId: $command->warehouseId,
                quantityDelta: $command->quantityDelta,
                note: $command->note,
                meta: $command->meta,
            ), $actor),
            Product::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
