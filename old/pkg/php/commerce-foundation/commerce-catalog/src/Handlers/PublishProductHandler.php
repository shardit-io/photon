<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Handlers;

use Illuminate\Support\Facades\DB;
use Init\Commerce\Catalog\Aggregates\Product;
use Init\Commerce\Catalog\Authorization\CatalogMutationGuard;
use Init\Commerce\Catalog\Commands\PublishProduct;
use Init\Commerce\Catalog\Events\PriceChanged;
use Init\Commerce\Catalog\Events\ProductPublished;
use Init\Commerce\Catalog\Events\StatusChanged;
use Init\Commerce\Catalog\Support\ProductAggregateHydrator;
use Init\Commerce\Catalog\Support\ProductPayload;
use Init\Photon\VersionedState\EventStore;

final class PublishProductHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly ProductAggregateHydrator $aggregates,
        private readonly CatalogMutationGuard $guard,
    ) {}

    public function handle(PublishProduct $command): void
    {
        $actor = $this->guard->authorize();
        $aggregate = $this->aggregates->load($command->aggregateId);

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf(
                'Cannot publish missing catalog item [%s].',
                $command->aggregateId,
            ));
        }

        $payload = $aggregate->draftPayload();

        if (! is_array($payload)) {
            throw new \LogicException('There is no draft to publish.');
        }

        $previousPayload = $aggregate->currentPayload();
        $expectedVersion = $command->expectedAggregateVersion;

        DB::transaction(function () use ($command, $payload, $previousPayload, $actor, &$expectedVersion): void {
            $this->events->append(
                $this->guard->stampActor(new ProductPublished(
                    productId: $command->aggregateId,
                    payload: $payload,
                ), $actor),
                Product::TYPE,
                $command->aggregateId,
                $expectedVersion,
            );

            $expectedVersion++;

            if ($previousPayload === null || ProductPayload::priceSnapshot($previousPayload) !== ProductPayload::priceSnapshot($payload)) {
                $this->events->append(
                    $this->guard->stampActor(new PriceChanged(
                        productId: $command->aggregateId,
                        basePriceAmount: (int) $payload['base_price_amount'],
                        manualPriceAmount: isset($payload['manual_price_amount']) ? (int) $payload['manual_price_amount'] : null,
                        effectivePriceAmount: (int) $payload['effective_price_amount'],
                        currency: (string) $payload['currency'],
                        pricingSource: (string) $payload['pricing_source'],
                    ), $actor),
                    Product::TYPE,
                    $command->aggregateId,
                    $expectedVersion,
                );

                $expectedVersion++;
            }

            if (($previousPayload['status'] ?? null) !== ($payload['status'] ?? null)) {
                $this->events->append(
                    $this->guard->stampActor(new StatusChanged(
                        productId: $command->aggregateId,
                        status: (string) $payload['status'],
                    ), $actor),
                    Product::TYPE,
                    $command->aggregateId,
                    $expectedVersion,
                );
            }
        });
    }
}
