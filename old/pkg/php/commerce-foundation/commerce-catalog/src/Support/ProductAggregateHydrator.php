<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Support;

use Init\Commerce\Catalog\Aggregates\Product;
use Init\Photon\VersionedState\EventStore;

final class ProductAggregateHydrator
{
    public function __construct(
        private readonly EventStore $events,
    ) {}

    public function load(string $aggregateId): Product
    {
        return Product::reconstitute(
            $this->events->loadStream(Product::TYPE, $aggregateId),
        );
    }

    public function loadForRelease(string $aggregateId, string $releaseId): Product
    {
        return $this->loadReleaseOnto($this->load($aggregateId), $aggregateId, $releaseId);
    }

    public function loadReleaseOnto(Product $aggregate, string $aggregateId, string $releaseId): Product
    {
        foreach ($this->events->loadReleaseStream($releaseId, Product::TYPE, $aggregateId) as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    public function loadUpToEvent(string $aggregateId, string $eventId): Product
    {
        $aggregate = new Product;

        foreach ($this->events->loadStream(Product::TYPE, $aggregateId) as $event) {
            $aggregate->apply($event);

            if ($event->eventId === $eventId) {
                break;
            }
        }

        return $aggregate;
    }
}
