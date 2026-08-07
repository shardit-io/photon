<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Handlers;

use Init\Commerce\Catalog\Aggregates\Product;
use Init\Commerce\Catalog\Authorization\CatalogMutationGuard;
use Init\Commerce\Catalog\Commands\CreateProduct;
use Init\Commerce\Catalog\Events\ProductCreated;
use Init\Commerce\Catalog\Support\ProductPriceResolver;
use Init\Photon\VersionedState\EventStore;

final class CreateProductHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly ProductPriceResolver $prices,
        private readonly CatalogMutationGuard $guard,
    ) {}

    public function handle(CreateProduct $command): void
    {
        $actor = $this->guard->authorize();
        $payload = $this->prices->resolve($command->payload);

        $this->events->append(
            $this->guard->stampActor(new ProductCreated(
                productId: $command->aggregateId,
                payload: $payload,
            ), $actor),
            Product::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
