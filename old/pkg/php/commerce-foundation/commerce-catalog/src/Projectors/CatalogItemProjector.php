<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Projectors;

use Illuminate\Support\Facades\DB;
use Init\Commerce\Catalog\Events\InventoryAdjusted;
use Init\Commerce\Catalog\Events\PriceChanged;
use Init\Commerce\Catalog\Events\ProductCorrected;
use Init\Commerce\Catalog\Events\ProductCreated;
use Init\Commerce\Catalog\Events\ProductDraftSaved;
use Init\Commerce\Catalog\Events\ProductLegacyImported;
use Init\Commerce\Catalog\Events\ProductPublished;
use Init\Commerce\Catalog\Events\StatusChanged;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Catalog\Support\ProductAggregateHydrator;
use Init\Commerce\Catalog\Support\ProductEventQuery;
use Init\Commerce\Catalog\Support\ProductPayload;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;

final class CatalogItemProjector extends Projector
{
    public function __construct(
        private readonly ProductAggregateHydrator $aggregates,
        private readonly ProductEventQuery $history,
        private readonly ProjectorContext $context,
    ) {}

    protected function applyProductLegacyImported(ProductLegacyImported $event): void
    {
        $record = $this->findRecord($event->productId);

        $this->persistSnapshot(
            productId: $event->productId,
            visiblePayload: $event->payload,
            currentPayload: $event->payload,
            draftPayload: null,
            currentAggregateVersion: 0,
            draftAggregateVersion: null,
            event: $event,
            record: $record,
        );
    }

    protected function applyProductCreated(ProductCreated $event): void
    {
        $version = $this->currentAggregateVersion();

        $this->persistSnapshot(
            productId: $event->productId,
            visiblePayload: $event->payload,
            currentPayload: null,
            draftPayload: $event->payload,
            currentAggregateVersion: $version,
            draftAggregateVersion: $version,
            event: $event,
            record: null,
        );
    }

    protected function applyProductDraftSaved(ProductDraftSaved $event): void
    {
        $record = $this->findRecord($event->productId);
        $currentPayload = $this->decodeJson($record?->current_payload);
        $version = $this->currentAggregateVersion();

        $this->persistSnapshot(
            productId: $event->productId,
            visiblePayload: $currentPayload ?? $event->payload,
            currentPayload: $currentPayload,
            draftPayload: $event->payload,
            currentAggregateVersion: $currentPayload === null ? $version : (int) ($record?->current_aggregate_version ?? $version),
            draftAggregateVersion: $version,
            event: $event,
            record: $record,
        );
    }

    protected function applyProductPublished(ProductPublished $event): void
    {
        $version = $this->currentAggregateVersion();

        $this->persistSnapshot(
            productId: $event->productId,
            visiblePayload: $event->payload,
            currentPayload: $event->payload,
            draftPayload: null,
            currentAggregateVersion: $version,
            draftAggregateVersion: null,
            event: $event,
            record: $this->findRecord($event->productId),
        );
    }

    protected function applyProductCorrected(ProductCorrected $event): void
    {
        $this->persistAtEvent($event->productId, $event);
    }

    protected function applyPriceChanged(PriceChanged $event): void
    {
        $record = $this->requireRecord($event->productId);
        $currentPayload = $this->decodeJson($record->current_payload);
        $draftPayload = $this->decodeJson($record->draft_payload);
        $patch = [
            'base_price_amount' => $event->basePriceAmount,
            'manual_price_amount' => $event->manualPriceAmount,
            'effective_price_amount' => $event->effectivePriceAmount,
            'currency' => $event->currency,
            'pricing_source' => $event->pricingSource,
        ];

        if ($currentPayload !== null) {
            $currentPayload = ProductPayload::merge($currentPayload, $patch);
        } elseif ($draftPayload !== null) {
            $draftPayload = ProductPayload::merge($draftPayload, $patch);
        }

        $version = $this->currentAggregateVersion();

        $this->persistSnapshot(
            productId: $event->productId,
            visiblePayload: $currentPayload ?? $draftPayload ?? $patch,
            currentPayload: $currentPayload,
            draftPayload: $draftPayload,
            currentAggregateVersion: $currentPayload !== null ? $version : (int) ($record->current_aggregate_version ?? $version),
            draftAggregateVersion: $draftPayload !== null
                ? ($currentPayload === null ? $version : (int) ($record->draft_aggregate_version ?? $version))
                : null,
            event: $event,
            record: $record,
        );
    }

    protected function applyStatusChanged(StatusChanged $event): void
    {
        $record = $this->requireRecord($event->productId);
        $currentPayload = $this->decodeJson($record->current_payload);
        $draftPayload = $this->decodeJson($record->draft_payload);
        $patch = ['status' => $event->status];

        if ($currentPayload !== null) {
            $currentPayload = ProductPayload::merge($currentPayload, $patch);
        } elseif ($draftPayload !== null) {
            $draftPayload = ProductPayload::merge($draftPayload, $patch);
        }

        $version = $this->currentAggregateVersion();

        $this->persistSnapshot(
            productId: $event->productId,
            visiblePayload: $currentPayload ?? $draftPayload ?? $patch,
            currentPayload: $currentPayload,
            draftPayload: $draftPayload,
            currentAggregateVersion: $currentPayload !== null ? $version : (int) ($record->current_aggregate_version ?? $version),
            draftAggregateVersion: $draftPayload !== null
                ? ($currentPayload === null ? $version : (int) ($record->draft_aggregate_version ?? $version))
                : null,
            event: $event,
            record: $record,
        );
    }

    protected function applyInventoryAdjusted(InventoryAdjusted $event): void
    {
        $record = $this->requireRecord($event->productId);
        $currentPayload = $this->decodeJson($record->current_payload);
        $draftPayload = $this->decodeJson($record->draft_payload);
        $version = $this->currentAggregateVersion();

        $this->persistSnapshot(
            productId: $event->productId,
            visiblePayload: $currentPayload ?? $draftPayload ?? ProductPayload::fromProjection($record),
            currentPayload: $currentPayload,
            draftPayload: $draftPayload,
            currentAggregateVersion: $version,
            draftAggregateVersion: $draftPayload === null ? null : $version,
            event: $event,
            record: $record,
        );
    }

    private function persistAtEvent(string $productId, Event $event): void
    {
        $aggregate = $this->aggregates->loadUpToEvent($productId, $event->eventId);
        $visiblePayload = $aggregate->visiblePayload();

        if (! is_array($visiblePayload)) {
            return;
        }

        $this->persistSnapshot(
            productId: $productId,
            visiblePayload: $visiblePayload,
            currentPayload: $aggregate->currentPayload(),
            draftPayload: $aggregate->draftPayload(),
            currentAggregateVersion: $aggregate->currentAggregateVersion(),
            draftAggregateVersion: $aggregate->draftAggregateVersion(),
            event: $event,
            record: $this->findRecord($productId),
        );
    }

    private function encodeJson(?array $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, mixed>  $visiblePayload
     * @param  array<string, mixed>|null  $currentPayload
     * @param  array<string, mixed>|null  $draftPayload
     */
    private function persistSnapshot(
        string $productId,
        array $visiblePayload,
        ?array $currentPayload,
        ?array $draftPayload,
        int $currentAggregateVersion,
        ?int $draftAggregateVersion,
        Event $event,
        ?CatalogItem $record,
    ): void {
        $attributes = ProductPayload::projectionAttributes($visiblePayload);
        $timestamp = now()->utc()->format('Y-m-d H:i:s.u');
        $row = [
            ...$attributes,
            'meta' => $this->encodeJson($attributes['meta'] ?? []),
            'current_payload' => $this->encodeJson($currentPayload),
            'draft_payload' => $this->encodeJson($draftPayload),
            'current_aggregate_version' => $currentAggregateVersion,
            'draft_aggregate_version' => $draftAggregateVersion,
            'draft_base_event_id' => $this->draftBaseEventId($productId, $record, $currentPayload, $draftPayload),
            'draft_stale_since' => null,
            'schema_version' => max((int) ($record?->schema_version ?? 0), $event::schemaVersion()),
            'updated_at' => $timestamp,
        ];

        if ($record === null) {
            DB::table('commerce_catalog_items')->insert([
                'id' => $productId,
                'created_at' => $timestamp,
                ...$row,
            ]);

            return;
        }

        DB::table('commerce_catalog_items')
            ->where('id', $productId)
            ->update($row);
    }

    private function currentAggregateVersion(): int
    {
        return $this->context->currentDispatch()?->aggregateVersion ?? 0;
    }

    private function findRecord(string $productId): ?CatalogItem
    {
        return CatalogItem::query()
            ->withReleasePlaceholders()
            ->find($productId);
    }

    private function requireRecord(string $productId): CatalogItem
    {
        return $this->findRecord($productId)
            ?? throw new \LogicException(sprintf(
                'Catalog projection row [%s] is missing during product projection.',
                $productId,
            ));
    }

    /**
     * @param  array<string, mixed>|null  $currentPayload
     * @param  array<string, mixed>|null  $draftPayload
     */
    private function draftBaseEventId(
        string $productId,
        ?CatalogItem $record,
        ?array $currentPayload,
        ?array $draftPayload,
    ): ?string {
        if ($draftPayload === null || $currentPayload === null) {
            return null;
        }

        $existingDraftPayload = $this->decodeJson($record?->draft_payload);
        if ($existingDraftPayload !== null && is_string($record?->draft_base_event_id) && $record->draft_base_event_id !== '') {
            return $record->draft_base_event_id;
        }

        return $this->history->latestPublishedEventId($productId);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }
}
