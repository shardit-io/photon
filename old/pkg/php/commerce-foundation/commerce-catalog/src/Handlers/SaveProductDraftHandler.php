<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Handlers;

use Init\Commerce\Catalog\Aggregates\Product;
use Init\Commerce\Catalog\Authorization\CatalogMutationGuard;
use Init\Commerce\Catalog\Commands\SaveProductDraft;
use Init\Commerce\Catalog\Events\ProductDraftSaved;
use Init\Commerce\Catalog\Support\ProductAggregateHydrator;
use Init\Commerce\Catalog\Support\ProductPayload;
use Init\Commerce\Catalog\Support\ProductPriceResolver;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;

final class SaveProductDraftHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly ProductAggregateHydrator $aggregates,
        private readonly ProductPriceResolver $prices,
        private readonly CatalogMutationGuard $guard,
        private readonly ReleaseMutationGuard $releaseGuard,
    ) {}

    public function handle(SaveProductDraft $command): void
    {
        $actor = $this->guard->authorize();

        if ($command->releaseId !== null) {
            $this->releaseGuard->authorize();
        }

        $aggregate = $command->releaseId === null
            ? $this->aggregates->load($command->aggregateId)
            : $this->aggregates->loadForRelease($command->aggregateId, $command->releaseId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot save a draft for missing catalog item [%s].',
                $command->aggregateId,
            ));
        }

        $basePayload = ProductPayload::normalize(
            $aggregate->draftPayload() ?? $aggregate->currentPayload() ?? [],
        );
        $payload = $this->prices->resolve(
            ProductPayload::merge($basePayload, $command->payload),
        );

        $this->events->append(
            $this->guard->stampActor(new ProductDraftSaved(
                productId: $command->aggregateId,
                payload: $payload,
            ), $actor),
            Product::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
            $command->releaseId === null ? null : new AppendContext(releaseId: $command->releaseId),
        );
    }
}
