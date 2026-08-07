<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Support;

use Illuminate\Support\Facades\DB;
use Init\Commerce\Catalog\Aggregates\Product;
use Init\Commerce\Catalog\Events\InventoryAdjusted;
use Init\Commerce\Catalog\Events\PriceChanged;
use Init\Commerce\Catalog\Events\ProductCorrected;
use Init\Commerce\Catalog\Events\ProductCreated;
use Init\Commerce\Catalog\Events\ProductDraftSaved;
use Init\Commerce\Catalog\Events\ProductLegacyImported;
use Init\Commerce\Catalog\Events\ProductPublished;
use Init\Commerce\Catalog\Events\StatusChanged;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;

final class ProductEventQuery
{
    /**
     * @var list<class-string>
     */
    public const CORRECTABLE_EVENT_TYPES = [
        ProductLegacyImported::class,
        ProductCreated::class,
        ProductDraftSaved::class,
        ProductPublished::class,
        PriceChanged::class,
        StatusChanged::class,
    ];

    /**
     * @return array<string, mixed>
     */
    public function editorState(CatalogItem $record, string $surface = 'draft', ?string $releaseId = null): array
    {
        if ($surface === 'release' && is_string($releaseId) && $releaseId !== '') {
            return [
                'expected_aggregate_version' => $this->releaseVersion((string) $record->getKey(), $releaseId),
                'baseline_event_id' => $this->latestReleaseEventId((string) $record->getKey(), $releaseId),
                'comparison_surface' => 'release',
                'version_context' => 'release',
                'release_id' => $releaseId,
            ];
        }

        $hasDraft = is_array($record->draft_payload ?? null);
        $expected = $hasDraft
            ? (int) ($record->draft_aggregate_version ?? $record->current_aggregate_version ?? $record->version ?? 0)
            : (int) ($record->current_aggregate_version ?? $record->version ?? 0);

        return [
            'expected_aggregate_version' => $expected,
            'baseline_event_id' => $this->latestEventId((string) $record->getKey()),
            'comparison_surface' => $hasDraft ? 'draft' : 'current',
            'version_context' => $hasDraft ? 'draft' : 'current',
        ];
    }

    public function correctionTarget(string $productId, string $eventId): ?object
    {
        return $this->liveEventsQuery($productId)
            ->where('event_id', $eventId)
            ->first(['event_id', 'event_type', 'aggregate_version']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function historyRows(string $productId, int $limit = 100): array
    {
        $rows = $this->liveEventsQuery($productId)
            ->orderBy('aggregate_version')
            ->orderBy('recorded_at')
            ->orderBy('event_id')
            ->get();
        $payloadsByEventId = $this->payloadsByRows($rows->all());

        return collect($rows->all())
            ->reverse()
            ->take($limit)
            ->map(function (object $row) use ($payloadsByEventId): array {
                $metadata = $this->decodeJson($row->metadata);
                $eventType = (string) $row->event_type;
                $effectivePayload = $payloadsByEventId[(string) $row->event_id] ?? [];

                return [
                    'key' => (string) $row->event_id,
                    'event_id' => (string) $row->event_id,
                    'event_type' => $eventType,
                    'label' => $this->labelFor($eventType),
                    'aggregate_version' => (int) $row->aggregate_version,
                    'recorded_at' => (string) $row->recorded_at,
                    'actor' => $this->actorLabelFromMetadata($metadata),
                    'corrects_event_id' => $metadata['corrects_event_id'] ?? null,
                    'is_correctable' => in_array($eventType, self::CORRECTABLE_EVENT_TYPES, true),
                    'payload_json' => json_encode(
                        $effectivePayload,
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                    ),
                ];
            })
            ->all();
    }

    public function latestPublishedEventId(string $productId): ?string
    {
        $eventId = $this->liveEventsQuery($productId)
            ->whereIn('event_type', [ProductLegacyImported::class, ProductPublished::class])
            ->orderByDesc('aggregate_version')
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('event_id');

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    private function latestEventId(string $productId): ?string
    {
        $eventId = $this->liveEventsQuery($productId)
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('event_id');

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    private function latestReleaseEventId(string $productId, string $releaseId): ?string
    {
        $eventId = DB::table(EventStore::TABLE)
            ->where('aggregate_type', Product::TYPE)
            ->where('aggregate_id', $productId)
            ->where('release_id', $releaseId)
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('event_id');

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    private function releaseVersion(string $productId, string $releaseId): int
    {
        $version = DB::table(ReleaseAggregateVersionStore::TABLE)
            ->where('release_id', $releaseId)
            ->where('aggregate_type', Product::TYPE)
            ->where('aggregate_id', $productId)
            ->value('version');

        return $version === null ? 0 : max(0, (int) $version);
    }

    private function liveEventsQuery(string $productId)
    {
        return DB::table(EventStore::TABLE)
            ->where('aggregate_type', Product::TYPE)
            ->where('aggregate_id', $productId)
            ->whereNull('release_id');
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function labelFor(string $eventType): string
    {
        return match ($eventType) {
            ProductLegacyImported::class => 'Legacy imported',
            ProductCreated::class => 'Draft created',
            ProductDraftSaved::class => 'Draft saved',
            ProductPublished::class => 'Draft published',
            PriceChanged::class => 'Price changed',
            StatusChanged::class => 'Status changed',
            default => class_basename($eventType),
        };
    }

    private function eventFromRow(object $row): Event
    {
        $payload = $this->decodeJson($row->payload);
        $metadata = EventMetadata::fromArray($this->decodeJson($row->metadata));
        $eventId = (string) $row->event_id;
        $eventType = (string) $row->event_type;

        return match ($eventType) {
            ProductLegacyImported::class => new ProductLegacyImported(
                (string) ($payload['productId'] ?? $row->aggregate_id),
                is_array($payload['payload'] ?? null) ? $payload['payload'] : [],
                $eventId,
                $metadata,
            ),
            ProductCreated::class => new ProductCreated(
                (string) ($payload['productId'] ?? $row->aggregate_id),
                is_array($payload['payload'] ?? null) ? $payload['payload'] : [],
                $eventId,
                $metadata,
            ),
            ProductDraftSaved::class => new ProductDraftSaved(
                (string) ($payload['productId'] ?? $row->aggregate_id),
                is_array($payload['payload'] ?? null) ? $payload['payload'] : [],
                $eventId,
                $metadata,
            ),
            ProductPublished::class => new ProductPublished(
                (string) ($payload['productId'] ?? $row->aggregate_id),
                is_array($payload['payload'] ?? null) ? $payload['payload'] : [],
                $eventId,
                $metadata,
            ),
            ProductCorrected::class => new ProductCorrected(
                productId: (string) $row->aggregate_id,
                correctedEventId: (string) ($payload['correctedEventId'] ?? ''),
                correctedEventType: (string) ($payload['correctedEventType'] ?? ''),
                correctedAggregateVersion: (int) ($payload['correctedAggregateVersion'] ?? 0),
                replacementPayload: is_array($payload['replacementPayload'] ?? null) ? $payload['replacementPayload'] : [],
                reason: (string) ($payload['reason'] ?? ''),
                eventId: $eventId,
                metadata: $metadata,
            ),
            PriceChanged::class => new PriceChanged(
                productId: (string) $row->aggregate_id,
                basePriceAmount: (int) ($payload['basePriceAmount'] ?? 0),
                manualPriceAmount: isset($payload['manualPriceAmount']) ? (int) $payload['manualPriceAmount'] : null,
                effectivePriceAmount: (int) ($payload['effectivePriceAmount'] ?? 0),
                currency: (string) ($payload['currency'] ?? ''),
                pricingSource: (string) ($payload['pricingSource'] ?? ''),
                eventId: $eventId,
                metadata: $metadata,
            ),
            StatusChanged::class => new StatusChanged(
                productId: (string) $row->aggregate_id,
                status: (string) ($payload['status'] ?? ''),
                eventId: $eventId,
                metadata: $metadata,
            ),
            default => throw new \LogicException(sprintf(
                'Unsupported product history event [%s].',
                $eventType,
            )),
        };
    }

    /**
     * @param  list<object>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function payloadsByRows(array $rows): array
    {
        $aggregate = new Product;
        $payloads = [];

        foreach ($rows as $row) {
            $eventType = (string) $row->event_type;

            if ($eventType === InventoryAdjusted::class) {
                $payloads[(string) $row->event_id] = $aggregate->visiblePayload() ?? [];

                continue;
            }

            $event = $this->eventFromRow($row);
            $aggregate->apply($event);
            $payloads[$event->eventId] = $aggregate->visiblePayload() ?? [];
        }

        return $payloads;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function actorLabelFromMetadata(array $metadata): ?string
    {
        $actor = $metadata['actor'] ?? null;

        if (! is_string($actor) || $actor === '') {
            return null;
        }

        $decoded = json_decode($actor, true);

        if (is_array($decoded)) {
            return $decoded['label'] ?? $decoded['id'] ?? null;
        }

        return $actor;
    }
}
