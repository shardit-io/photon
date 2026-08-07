<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Aggregates;

use Init\Commerce\Catalog\Events\InventoryAdjusted;
use Init\Commerce\Catalog\Events\PriceChanged;
use Init\Commerce\Catalog\Events\ProductCorrected;
use Init\Commerce\Catalog\Events\ProductCreated;
use Init\Commerce\Catalog\Events\ProductDraftSaved;
use Init\Commerce\Catalog\Events\ProductLegacyImported;
use Init\Commerce\Catalog\Events\ProductPublished;
use Init\Commerce\Catalog\Events\StatusChanged;
use Init\Commerce\Catalog\Support\ProductPayload;
use Init\Photon\VersionedState\Aggregate;

final class Product extends Aggregate
{
    public const TYPE = 'catalog_item';

    private bool $exists = false;

    /**
     * @var array<int, array{event_type: class-string, payload: array<string, mixed>}>
     */
    private array $snapshots = [];

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $priceSnapshots = [];

    /**
     * @var array<int, string>
     */
    private array $statuses = [];

    /**
     * @var array<string, mixed>|null
     */
    private ?array $currentPayload = null;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $draftPayload = null;

    private int $currentAggregateVersion = 0;

    private ?int $draftAggregateVersion = null;

    public static function reconstitute(iterable $events): self
    {
        $aggregate = new self;

        foreach ($events as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function currentPayload(): ?array
    {
        return $this->currentPayload;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function draftPayload(): ?array
    {
        return $this->draftPayload;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function visiblePayload(): ?array
    {
        return $this->currentPayload ?? $this->draftPayload;
    }

    public function currentAggregateVersion(): int
    {
        if (! $this->exists) {
            return 0;
        }

        if ($this->currentPayload !== null || $this->draftPayload !== null) {
            return $this->version();
        }

        return $this->currentAggregateVersion;
    }

    public function draftAggregateVersion(): ?int
    {
        if ($this->draftPayload !== null) {
            return $this->version();
        }

        return $this->draftAggregateVersion;
    }

    protected function applyProductLegacyImported(ProductLegacyImported $event): void
    {
        $this->snapshots[0] = [
            'event_type' => $event::class,
            'payload' => ProductPayload::normalize($event->payload),
        ];

        $this->recomputeState();
    }

    protected function applyProductCreated(ProductCreated $event): void
    {
        $this->snapshots[$this->version() + 1] = [
            'event_type' => $event::class,
            'payload' => ProductPayload::normalize($event->payload),
        ];

        $this->recomputeState();
    }

    protected function applyProductDraftSaved(ProductDraftSaved $event): void
    {
        $this->snapshots[$this->version() + 1] = [
            'event_type' => $event::class,
            'payload' => ProductPayload::normalize($event->payload),
        ];

        $this->recomputeState();
    }

    protected function applyProductPublished(ProductPublished $event): void
    {
        $this->snapshots[$this->version() + 1] = [
            'event_type' => $event::class,
            'payload' => ProductPayload::normalize($event->payload),
        ];

        $this->recomputeState();
    }

    protected function applyProductCorrected(ProductCorrected $event): void
    {
        if (isset($this->snapshots[$event->correctedAggregateVersion])) {
            $this->snapshots[$event->correctedAggregateVersion] = [
                'event_type' => $event->correctedEventType,
                'payload' => ProductPayload::normalize($event->replacementPayload),
            ];

            $this->recomputeState();

            return;
        }

        if ($event->correctedEventType === PriceChanged::class) {
            $this->priceSnapshots[$event->correctedAggregateVersion] = ProductPayload::priceSnapshot($event->replacementPayload);
            $this->recomputeState();

            return;
        }

        if ($event->correctedEventType === StatusChanged::class) {
            $this->statuses[$event->correctedAggregateVersion] = ProductPayload::normalize($event->replacementPayload)['status'];
            $this->recomputeState();
        }
    }

    protected function applyPriceChanged(PriceChanged $event): void
    {
        $this->priceSnapshots[$this->version() + 1] = [
            'base_price_amount' => $event->basePriceAmount,
            'manual_price_amount' => $event->manualPriceAmount,
            'effective_price_amount' => $event->effectivePriceAmount,
            'currency' => $event->currency,
            'pricing_source' => $event->pricingSource,
        ];

        $this->recomputeState();
    }

    protected function applyStatusChanged(StatusChanged $event): void
    {
        $this->statuses[$this->version() + 1] = $event->status;

        $this->recomputeState();
    }

    protected function applyInventoryAdjusted(InventoryAdjusted $event): void {}

    private function recomputeState(): void
    {
        $this->exists = $this->snapshots !== [];
        $this->currentPayload = null;
        $this->draftPayload = null;
        $this->currentAggregateVersion = 0;
        $this->draftAggregateVersion = null;

        $aggregateVersions = array_unique([
            ...array_keys($this->snapshots),
            ...array_keys($this->priceSnapshots),
            ...array_keys($this->statuses),
        ]);

        sort($aggregateVersions);

        foreach ($aggregateVersions as $aggregateVersion) {
            if (isset($this->snapshots[$aggregateVersion])) {
                $payload = ProductPayload::normalize($this->snapshots[$aggregateVersion]['payload']);

                switch ($this->snapshots[$aggregateVersion]['event_type']) {
                    case ProductLegacyImported::class:
                        $this->currentPayload = $payload;
                        $this->draftPayload = null;
                        $this->currentAggregateVersion = $aggregateVersion;
                        $this->draftAggregateVersion = null;
                        break;

                    case ProductCreated::class:
                        $this->currentPayload = null;
                        $this->draftPayload = $payload;
                        $this->currentAggregateVersion = $aggregateVersion;
                        $this->draftAggregateVersion = $aggregateVersion;
                        break;

                    case ProductDraftSaved::class:
                        $this->draftPayload = $payload;
                        if ($this->currentPayload === null) {
                            $this->currentAggregateVersion = $aggregateVersion;
                        }
                        $this->draftAggregateVersion = $aggregateVersion;
                        break;

                    case ProductPublished::class:
                        $this->currentPayload = $payload;
                        $this->draftPayload = null;
                        $this->currentAggregateVersion = $aggregateVersion;
                        $this->draftAggregateVersion = null;
                        break;
                }
            }

            if (isset($this->priceSnapshots[$aggregateVersion])) {
                $this->applyPriceSnapshot($this->priceSnapshots[$aggregateVersion], $aggregateVersion);
            }

            if (isset($this->statuses[$aggregateVersion])) {
                $this->applyStatusSnapshot($this->statuses[$aggregateVersion], $aggregateVersion);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applyPriceSnapshot(array $payload, int $aggregateVersion): void
    {
        if ($this->currentPayload !== null) {
            $this->currentPayload = ProductPayload::merge($this->currentPayload, $payload);
            $this->currentAggregateVersion = $aggregateVersion;

            return;
        }

        if ($this->draftPayload !== null) {
            $this->draftPayload = ProductPayload::merge($this->draftPayload, $payload);
            $this->currentAggregateVersion = $aggregateVersion;
            $this->draftAggregateVersion = $aggregateVersion;
        }
    }

    private function applyStatusSnapshot(string $status, int $aggregateVersion): void
    {
        $payload = ['status' => $status];

        if ($this->currentPayload !== null) {
            $this->currentPayload = ProductPayload::merge($this->currentPayload, $payload);
            $this->currentAggregateVersion = $aggregateVersion;

            return;
        }

        if ($this->draftPayload !== null) {
            $this->draftPayload = ProductPayload::merge($this->draftPayload, $payload);
            $this->currentAggregateVersion = $aggregateVersion;
            $this->draftAggregateVersion = $aggregateVersion;
        }
    }
}
