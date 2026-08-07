<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Releases;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Init\Commerce\Catalog\Aggregates\Product;
use Init\Commerce\Catalog\Events\PriceChanged;
use Init\Commerce\Catalog\Events\ProductPublished;
use Init\Commerce\Catalog\Events\StatusChanged;
use Init\Commerce\Catalog\Support\ProductAggregateHydrator;
use Init\Commerce\Catalog\Support\ProductPayload;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\ReleasePublishDriver;
use Init\Photon\VersionedState\Releases\ReleasePublishManifestEntry;
use Init\Photon\VersionedState\Releases\ReleasedAggregate;

final class ProductReleasePublishDriver implements ReleasePublishDriver
{
    public function __construct(
        private readonly ProductAggregateHydrator $aggregates,
        private readonly EventStore $events,
    ) {}

    public function publish(
        string $releaseId,
        ReleasedAggregate $aggregate,
        int $releaseVersion,
        ?DateTimeImmutable $publishedAt = null,
    ): ReleasePublishManifestEntry {
        $live = $this->aggregates->load($aggregate->aggregateId);
        $released = $this->aggregates->loadReleaseOnto(clone $live, $aggregate->aggregateId, $releaseId);
        $payload = $released->draftPayload() ?? $released->currentPayload();

        if (! is_array($payload)) {
            throw new \LogicException(sprintf(
                'Cannot publish release [%s] for missing catalog payload [%s].',
                $releaseId,
                $aggregate->aggregateId,
            ));
        }

        $liveVersionBefore = $live->version();
        $previousPayload = $live->currentPayload();
        $expectedVersion = $liveVersionBefore;

        DB::transaction(function () use ($aggregate, $payload, $previousPayload, &$expectedVersion): void {
            $this->events->append(
                new ProductPublished(
                    productId: $aggregate->aggregateId,
                    payload: $payload,
                ),
                Product::TYPE,
                $aggregate->aggregateId,
                $expectedVersion,
            );

            $expectedVersion++;

            if ($previousPayload === null || ProductPayload::priceSnapshot($previousPayload) !== ProductPayload::priceSnapshot($payload)) {
                $this->events->append(
                    new PriceChanged(
                        productId: $aggregate->aggregateId,
                        basePriceAmount: (int) $payload['base_price_amount'],
                        manualPriceAmount: isset($payload['manual_price_amount']) ? (int) $payload['manual_price_amount'] : null,
                        effectivePriceAmount: (int) $payload['effective_price_amount'],
                        currency: (string) $payload['currency'],
                        pricingSource: (string) $payload['pricing_source'],
                    ),
                    Product::TYPE,
                    $aggregate->aggregateId,
                    $expectedVersion,
                );

                $expectedVersion++;
            }

            if (($previousPayload['status'] ?? null) !== ($payload['status'] ?? null)) {
                $this->events->append(
                    new StatusChanged(
                        productId: $aggregate->aggregateId,
                        status: (string) $payload['status'],
                    ),
                    Product::TYPE,
                    $aggregate->aggregateId,
                    $expectedVersion,
                );

                $expectedVersion++;
            }
        });

        return new ReleasePublishManifestEntry(
            aggregateType: Product::TYPE,
            aggregateId: $aggregate->aggregateId,
            releaseVersion: $releaseVersion,
            liveVersionBefore: $liveVersionBefore,
            liveVersionAfter: $expectedVersion - 1,
            summary: [
                'name' => $payload['name'],
                'slug' => $payload['slug'],
                'status' => $payload['status'],
            ],
        );
    }
}
