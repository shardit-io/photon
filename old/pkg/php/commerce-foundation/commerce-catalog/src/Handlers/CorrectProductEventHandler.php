<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Handlers;

use Init\Commerce\Catalog\Aggregates\Product;
use Init\Commerce\Catalog\Authorization\CatalogMutationGuard;
use Init\Commerce\Catalog\Commands\CorrectProductEvent;
use Init\Commerce\Catalog\Events\ProductCorrected;
use Init\Commerce\Catalog\Support\ProductEventQuery;
use Init\Commerce\Catalog\Support\ProductPriceResolver;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;

final class CorrectProductEventHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly ProductEventQuery $history,
        private readonly ProductPriceResolver $prices,
        private readonly CatalogMutationGuard $guard,
    ) {}

    public function handle(CorrectProductEvent $command): void
    {
        $actor = $this->guard->authorize();
        $target = $this->history->correctionTarget($command->aggregateId, $command->correctedEventId);

        if ($target === null) {
            throw new \LogicException(sprintf(
                'Cannot correct missing product event [%s].',
                $command->correctedEventId,
            ));
        }

        if (! in_array((string) $target->event_type, ProductEventQuery::CORRECTABLE_EVENT_TYPES, true)) {
            throw new \LogicException(sprintf(
                'Event [%s] is not correctable for catalog items.',
                (string) $target->event_type,
            ));
        }

        $payload = $this->prices->resolve($command->replacementPayload);

        $this->events->append(
            $this->guard->stampActor(new ProductCorrected(
                productId: $command->aggregateId,
                correctedEventId: $command->correctedEventId,
                correctedEventType: (string) $target->event_type,
                correctedAggregateVersion: (int) $target->aggregate_version,
                replacementPayload: $payload,
                reason: $command->reason,
                metadata: new EventMetadata(
                    isCorrection: true,
                    correctsEventId: $command->correctedEventId,
                ),
            ), $actor),
            Product::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
