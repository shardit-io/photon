<?php

declare(strict_types=1);

namespace Init\Publication\Aggregates;

use Carbon\CarbonImmutable;
use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\HydratedStream;
use Init\Photon\VersionedState\Releases\Events\DraftConflictResolved;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Events\DraftRebased;
use Init\Photon\VersionedState\SnapshotCapable;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Events\PublicationArchived;
use Init\Publication\Events\PublicationCorrected;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDeleted;
use Init\Publication\Events\PublicationDraftDiscarded;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationLivePromoted;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Events\PublicationRestored;
use Init\Publication\Events\PublicationStateRestored;
use Init\Publication\Support\PublicationPayload;
use Ramsey\Uuid\Uuid;

final class Publication extends Aggregate implements SnapshotCapable
{
    public const TYPE = 'publication';

    /** @var array<string, array{type: class-string, event_id: string, version: int, payload: array<string, mixed>}> */
    private array $timeline = [];

    /** @var list<array{event_id: string, corrected_event_id: string, corrected_event_type: class-string}> */
    private array $correctionLog = [];

    /** @var array<string, mixed>|null */
    private ?array $snapshotState = null;

    private bool $exists = false;

    private string $publicationId = '';

    private string $entityCode = '';

    private string $slug = '';

    /** @var array<string, mixed>|null */
    private ?array $currentPayload = null;

    /** @var array<string, mixed>|null */
    private ?array $draftPayload = null;

    private int $currentAggregateVersion = 0;

    private ?int $draftAggregateVersion = null;

    private ?string $draftBaseEventId = null;

    private ?string $draftStaleSince = null;

    private ?int $draftBaseAggregateVersion = null;

    /** @var array<string, mixed> */
    private array $meta = [];

    private string $status = PublicationStatus::DRAFT->value;

    private ?string $publishedAt = null;

    private ?string $archivedAt = null;

    private int $schemaVersion = 1;

    private ?string $draftOpenedAfterEventId = null;

    private ?string $title = null;

    private mixed $content = null;

    private ?string $lastPublishedEventId = null;

    public static function reconstitute(iterable $events): self
    {
        $aggregate = new self;

        foreach ($events as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    public static function rehydrate(HydratedStream $stream): self
    {
        $aggregate = $stream->snapshot === null
            ? new self
            : self::fromSnapshotPayload($stream->snapshot->payload, $stream->snapshot->schemaVersion);

        foreach ($stream->events as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    public static function reconstituteLinearized(iterable $events, ?string $stopAtEventId = null): self
    {
        $aggregate = new self;

        foreach ($events as $event) {
            $aggregate->apply($event);

            if ($stopAtEventId !== null && $event->eventId === $stopAtEventId) {
                break;
            }
        }

        return $aggregate;
    }

    public static function previewCorrectionFromHistory(iterable $events, PublicationCorrected $correction): self
    {
        $aggregate = new self;
        $targetWasProjected = false;

        foreach ($events as $event) {
            $projected = self::projectHistoricalEventWithPreviewCorrection($event, $correction, $targetWasProjected);
            $aggregate->apply($projected);
        }

        $aggregate->appendCorrectionLog($correction);

        return $aggregate;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    public function publicationId(): string
    {
        return $this->publicationId;
    }

    public function entityCode(): string
    {
        return $this->entityCode;
    }

    public function slug(): string
    {
        return $this->slug;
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

    public function currentAggregateVersion(): int
    {
        return $this->currentAggregateVersion;
    }

    public function draftAggregateVersion(): ?int
    {
        return $this->draftAggregateVersion;
    }

    public function draftBaseEventId(): ?string
    {
        return $this->draftBaseEventId;
    }

    public function draftStaleSince(): ?string
    {
        return $this->draftStaleSince;
    }

    /**
     * @return array<string, mixed>
     */
    public function meta(): array
    {
        return $this->meta;
    }

    public function status(): PublicationStatus
    {
        return PublicationStatus::from($this->status);
    }

    public function publishedAt(): ?string
    {
        return $this->publishedAt;
    }

    public function archivedAt(): ?string
    {
        return $this->archivedAt;
    }

    public function schemaVersion(): int
    {
        return $this->schemaVersion;
    }

    public function title(): ?string
    {
        return $this->title;
    }

    public function content(): mixed
    {
        return $this->content;
    }

    public function lastPublishedEventId(): ?string
    {
        return $this->lastPublishedEventId;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function visiblePayload(): ?array
    {
        return $this->currentPayload ?? $this->draftPayload;
    }

    /**
     * @return array<string, mixed>
     */
    public function toSnapshotPayload(): array
    {
        return [
            'publication_id' => $this->publicationId,
            'version' => $this->version,
            'exists' => $this->exists,
            'entity_code' => $this->entityCode,
            'slug' => $this->slug,
            'current_payload' => $this->currentPayload,
            'draft_payload' => $this->draftPayload,
            'current_aggregate_version' => $this->currentAggregateVersion,
            'draft_aggregate_version' => $this->draftAggregateVersion,
            'draft_base_event_id' => $this->draftBaseEventId,
            'draft_base_aggregate_version' => $this->draftBaseAggregateVersion,
            'draft_stale_since' => $this->draftStaleSince,
            'meta' => $this->meta,
            'status' => $this->status,
            'published_at' => $this->publishedAt,
            'archived_at' => $this->archivedAt,
            'schema_version' => $this->schemaVersion,
            'draft_opened_after_event_id' => $this->draftOpenedAfterEventId,
            'title' => $this->title,
            'content' => $this->content,
            'last_published_event_id' => $this->lastPublishedEventId,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromSnapshotPayload(array $payload, int $schemaVersion): static
    {
        $aggregate = new self;
        $aggregate->snapshotState = self::normalizeSnapshotState($payload, $schemaVersion);
        $aggregate->applySnapshotState($aggregate->snapshotState);
        $aggregate->timeline = [];
        $aggregate->correctionLog = [];

        return $aggregate;
    }

    public static function snapshotSchemaVersion(): int
    {
        return 1;
    }

    protected function applyPublicationCreated(PublicationCreated $event): void
    {
        $this->publicationId = $event->publicationId;

        $this->record($event::class, $event->eventId, [
            'entity_code' => $event->entityCode,
            'slug' => $event->slug,
            'payload' => $event->payload,
        ]);
    }

    protected function applyPublicationDraftSaved(PublicationDraftSaved $event): void
    {
        $this->record($event::class, $event->eventId, [
            'slug' => $event->slug,
            'payload' => $event->payload,
        ]);
    }

    protected function applyPublicationLivePromoted(PublicationLivePromoted $event): void
    {
        $this->publicationId = $event->publicationId;

        $this->record($event::class, $event->eventId, [
            'entity_code' => $event->entityCode,
            'slug' => $event->slug,
            'payload' => $event->payload,
            'release_id' => $event->releaseId,
        ]);
    }

    protected function applyPublicationPublished(PublicationPublished $event): void
    {
        $this->record($event::class, $event->eventId, [
            'slug' => is_string($event->payload['slug'] ?? null) ? $event->payload['slug'] : $this->slug,
            'payload' => $event->payload,
        ]);
    }

    protected function applyPublicationDraftDiscarded(PublicationDraftDiscarded $event): void
    {
        $this->record($event::class, $event->eventId, []);
    }

    protected function applyPublicationArchived(PublicationArchived $event): void
    {
        $this->record($event::class, $event->eventId, [
            'archived_at' => $event->archivedAt,
        ]);
    }

    protected function applyPublicationRestored(PublicationRestored $event): void
    {
        $this->record($event::class, $event->eventId, [
            'restored_status' => $event->restoredStatus,
            'published_at' => $event->publishedAt,
        ]);
    }

    protected function applyPublicationDeleted(PublicationDeleted $event): void
    {
        $this->snapshotState = $this->normalizedReplacementSnapshot([
            'publication_id' => $event->publicationId,
            'exists' => false,
        ]);
        $this->timeline = [];
        $this->correctionLog = [];
        $this->applySnapshotState($this->snapshotState);
    }

    protected function applyPublicationStateRestored(PublicationStateRestored $event): void
    {
        $this->snapshotState = $this->normalizedReplacementSnapshot($event->snapshot + [
            'publication_id' => $event->publicationId,
        ]);
        $this->timeline = [];
        $this->correctionLog = [];
        $this->applySnapshotState($this->snapshotState);
    }

    protected function applyPublicationCorrected(PublicationCorrected $event): void
    {
        $this->appendCorrectionLog($event);

        if (! $this->mergeCorrectionIntoTimeline($event)) {
            return;
        }

        $this->rebuildFromHistory();
    }

    protected function applyDraftMarkedStale(DraftMarkedStale $event): void
    {
        if ($this->draftPayload === null) {
            return;
        }

        $this->draftStaleSince = $event->staleSince;
    }

    protected function applyDraftRebased(DraftRebased $event): void
    {
        $this->applyResolvedDraft($event->slug, $event->draftPayload, $event->rebasedToEventId, $event->eventId);
    }

    protected function applyDraftConflictResolved(DraftConflictResolved $event): void
    {
        $this->applyResolvedDraft($event->slug, $event->draftPayload, $event->rebasedToEventId, $event->eventId);
    }

    /**
     * @param  class-string  $type
     * @param  array<string, mixed>  $payload
     */
    private function record(string $type, string $eventId, array $payload): void
    {
        $this->exists = true;
        $record = [
            'type' => $type,
            'event_id' => $eventId,
            'version' => $this->version + 1,
            'payload' => $payload,
        ];
        $this->timeline[$eventId] = $record;

        $this->applyRecordedState($record);
    }

    /**
     * @param  array{type: class-string, event_id: string, version: int, payload: array<string, mixed>}  $record
     */
    private function applyRecordedState(array $record): void
    {
        $payload = $record['payload'];
        $version = $record['version'];

        switch ($record['type']) {
            case PublicationCreated::class:
                $this->entityCode = (string) ($payload['entity_code'] ?? $this->entityCode);
                $this->slug = (string) ($payload['slug'] ?? $this->slug);
                $this->currentPayload = null;
                $this->draftPayload = PublicationPayload::normalize((array) ($payload['payload'] ?? []));
                $this->currentAggregateVersion = $version;
                $this->draftAggregateVersion = $version;
                $this->draftBaseEventId = null;
                $this->draftBaseAggregateVersion = null;
                $this->draftStaleSince = null;
                $this->draftOpenedAfterEventId = null;
                $this->status = PublicationStatus::DRAFT->value;
                $this->publishedAt = null;
                $this->archivedAt = null;
                $this->lastPublishedEventId = null;
                break;

            case PublicationDraftSaved::class:
                $this->slug = (string) ($payload['slug'] ?? $this->slug);
                $this->draftPayload = PublicationPayload::normalize((array) ($payload['payload'] ?? []));
                $this->draftAggregateVersion = $version;

                if ($this->currentPayload === null) {
                    $this->currentAggregateVersion = $version;
                    $this->status = PublicationStatus::DRAFT->value;
                } elseif ($this->draftBaseEventId === null) {
                    $this->draftBaseEventId = $this->lastPublishedEventId;
                    $this->draftBaseAggregateVersion = $this->currentAggregateVersion;
                    $this->draftOpenedAfterEventId = $record['event_id'];
                    $this->draftStaleSince = null;
                }
                break;

            case PublicationLivePromoted::class:
                $this->entityCode = (string) ($payload['entity_code'] ?? $this->entityCode);
                $this->slug = (string) ($payload['slug'] ?? $this->slug);
                $this->currentPayload = PublicationPayload::normalize((array) ($payload['payload'] ?? []));
                $this->currentAggregateVersion = $version;
                $this->publishedAt = $this->currentPayload['published_at'];
                $this->status = PublicationStatus::PUBLISHED->value;
                $this->archivedAt = null;
                $this->lastPublishedEventId = $record['event_id'];
                break;

            case PublicationPublished::class:
                $this->slug = (string) ($payload['slug'] ?? $this->slug);
                $this->currentPayload = PublicationPayload::normalize((array) ($payload['payload'] ?? []));
                $this->draftPayload = null;
                $this->currentAggregateVersion = $version;
                $this->draftAggregateVersion = null;
                $this->draftBaseEventId = null;
                $this->draftBaseAggregateVersion = null;
                $this->draftStaleSince = null;
                $this->draftOpenedAfterEventId = null;
                $this->publishedAt = $this->currentPayload['published_at'];
                $this->status = PublicationStatus::PUBLISHED->value;
                $this->archivedAt = null;
                $this->lastPublishedEventId = $record['event_id'];
                break;

            case PublicationDraftDiscarded::class:
                $this->draftPayload = null;
                $this->draftAggregateVersion = null;
                $this->draftBaseEventId = null;
                $this->draftBaseAggregateVersion = null;
                $this->draftStaleSince = null;
                $this->draftOpenedAfterEventId = null;
                $this->currentAggregateVersion = $version;
                $this->status = $this->currentPayload === null
                    ? PublicationStatus::DRAFT->value
                    : $this->status;
                break;

            case PublicationArchived::class:
                $this->status = PublicationStatus::ARCHIVED->value;
                $this->archivedAt = (string) ($payload['archived_at'] ?? $this->archivedAt);
                $this->currentAggregateVersion = $version;
                break;

            case PublicationRestored::class:
                $this->status = (string) ($payload['restored_status'] ?? PublicationStatus::PUBLISHED->value);
                $this->publishedAt = (string) ($payload['published_at'] ?? $this->publishedAt);
                $this->archivedAt = null;
                $this->currentAggregateVersion = $version;
                break;
        }

        $this->refreshVisiblePayloadState();
    }

    private function rebuildFromHistory(): void
    {
        $timeline = $this->timeline;
        $corrections = $this->correctionLog;

        if ($this->snapshotState !== null) {
            $this->applySnapshotState($this->snapshotState);
        } else {
            $this->resetState();
        }

        $this->timeline = $timeline;
        $this->correctionLog = $corrections;
        $this->exists = ($this->snapshotState['exists'] ?? false) || $timeline !== [];

        foreach ($timeline as $record) {
            $this->applyRecordedState($record);
        }
    }

    private function appendCorrectionLog(PublicationCorrected $event): void
    {
        $this->correctionLog[] = [
            'event_id' => $event->eventId,
            'corrected_event_id' => $event->correctedEventId,
            'corrected_event_type' => $event->correctedEventType,
        ];
    }

    private function mergeCorrectionIntoTimeline(PublicationCorrected $event): bool
    {
        if (! isset($this->timeline[$event->correctedEventId])) {
            return false;
        }

        $record = $this->timeline[$event->correctedEventId];

        if ($record['type'] !== $event->correctedEventType) {
            return false;
        }

        $record['payload'] = array_replace_recursive($record['payload'], $event->replacementPayload);
        $this->timeline[$event->correctedEventId] = $record;

        return true;
    }

    private function refreshVisiblePayloadState(): void
    {
        $visiblePayload = $this->visiblePayload();
        $this->meta = is_array($visiblePayload) ? ($visiblePayload['meta'] ?? []) : [];
        $this->title = PublicationPayload::title($visiblePayload);
        $this->content = PublicationPayload::content($visiblePayload);
    }

    /**
     * @param  array<string, mixed>  $draftPayload
     */
    private function applyResolvedDraft(
        string $slug,
        array $draftPayload,
        string $rebasedToEventId,
        string $eventId,
    ): void {
        $this->slug = $slug;
        $this->draftPayload = PublicationPayload::normalize($draftPayload);
        $this->draftAggregateVersion = $this->version + 1;
        $this->draftBaseEventId = $rebasedToEventId;
        $this->draftBaseAggregateVersion = $this->currentAggregateVersion;
        $this->draftStaleSince = null;
        $this->draftOpenedAfterEventId = $eventId;

        $this->refreshVisiblePayloadState();
    }

    private static function projectHistoricalEventWithPreviewCorrection(
        object $event,
        PublicationCorrected $correction,
        bool &$targetWasProjected,
    ): object {
        if ($targetWasProjected) {
            return $event;
        }

        if ($event->eventId !== $correction->correctedEventId || $event::class !== $correction->correctedEventType) {
            return $event;
        }

        $targetWasProjected = true;

        return self::withCorrectionReplacement($event, $correction);
    }

    private static function withCorrectionReplacement(object $event, PublicationCorrected $correction): object
    {
        return match (true) {
            $event instanceof PublicationCreated => new PublicationCreated(
                publicationId: $event->publicationId,
                entityCode: (string) ($correction->replacementPayload['entity_code'] ?? $event->entityCode),
                slug: (string) ($correction->replacementPayload['slug'] ?? $event->slug),
                payload: array_replace_recursive($event->payload, (array) ($correction->replacementPayload['payload'] ?? [])),
                eventId: $event->eventId,
                metadata: $event->metadata,
            ),
            $event instanceof PublicationDraftSaved => new PublicationDraftSaved(
                publicationId: $event->publicationId,
                slug: (string) ($correction->replacementPayload['slug'] ?? $event->slug),
                payload: array_replace_recursive($event->payload, (array) ($correction->replacementPayload['payload'] ?? [])),
                eventId: $event->eventId,
                metadata: $event->metadata,
            ),
            $event instanceof PublicationPublished => new PublicationPublished(
                publicationId: $event->publicationId,
                payload: array_replace_recursive($event->payload, (array) ($correction->replacementPayload['payload'] ?? [])),
                eventId: $event->eventId,
                metadata: $event->metadata,
            ),
            $event instanceof PublicationArchived => new PublicationArchived(
                publicationId: $event->publicationId,
                archivedAt: (string) ($correction->replacementPayload['archived_at'] ?? $event->archivedAt),
                eventId: $event->eventId,
                metadata: $event->metadata,
            ),
            $event instanceof PublicationRestored => new PublicationRestored(
                publicationId: $event->publicationId,
                restoredStatus: (string) ($correction->replacementPayload['restored_status'] ?? $event->restoredStatus),
                publishedAt: array_key_exists('published_at', $correction->replacementPayload)
                    ? ($correction->replacementPayload['published_at'] !== null ? (string) $correction->replacementPayload['published_at'] : null)
                    : $event->publishedAt,
                eventId: $event->eventId,
                metadata: $event->metadata,
            ),
            default => $event,
        };
    }

    private static function eventTimestamp(string $eventId): CarbonImmutable
    {
        return CarbonImmutable::instance(
            Uuid::fromString($eventId)->getDateTime()->setTimezone(new \DateTimeZone('UTC')),
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private static function normalizeSnapshotState(array $payload, int $schemaVersion): array
    {
        return [
            'publication_id' => (string) ($payload['publication_id'] ?? ''),
            'version' => (int) ($payload['version'] ?? 0),
            'exists' => (bool) ($payload['exists'] ?? false),
            'entity_code' => (string) ($payload['entity_code'] ?? ''),
            'slug' => (string) ($payload['slug'] ?? ''),
            'current_payload' => is_array($payload['current_payload'] ?? null) ? $payload['current_payload'] : null,
            'draft_payload' => is_array($payload['draft_payload'] ?? null) ? $payload['draft_payload'] : null,
            'current_aggregate_version' => (int) ($payload['current_aggregate_version'] ?? 0),
            'draft_aggregate_version' => isset($payload['draft_aggregate_version'])
                ? (int) $payload['draft_aggregate_version']
                : null,
            'draft_base_event_id' => isset($payload['draft_base_event_id'])
                ? (string) $payload['draft_base_event_id']
                : null,
            'draft_base_aggregate_version' => isset($payload['draft_base_aggregate_version'])
                ? (int) $payload['draft_base_aggregate_version']
                : null,
            'draft_stale_since' => isset($payload['draft_stale_since'])
                ? (string) $payload['draft_stale_since']
                : null,
            'meta' => is_array($payload['meta'] ?? null) ? $payload['meta'] : [],
            'status' => (string) ($payload['status'] ?? PublicationStatus::DRAFT->value),
            'published_at' => isset($payload['published_at']) ? (string) $payload['published_at'] : null,
            'archived_at' => isset($payload['archived_at']) ? (string) $payload['archived_at'] : null,
            'schema_version' => (int) ($payload['schema_version'] ?? $schemaVersion),
            'draft_opened_after_event_id' => isset($payload['draft_opened_after_event_id'])
                ? (string) $payload['draft_opened_after_event_id']
                : null,
            'title' => isset($payload['title']) ? (string) $payload['title'] : null,
            'content' => $payload['content'] ?? null,
            'last_published_event_id' => isset($payload['last_published_event_id'])
                ? (string) $payload['last_published_event_id']
                : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function applySnapshotState(array $payload): void
    {
        $this->publicationId = (string) $payload['publication_id'];
        $this->version = (int) $payload['version'];
        $this->exists = (bool) $payload['exists'];
        $this->entityCode = (string) $payload['entity_code'];
        $this->slug = (string) $payload['slug'];
        $this->currentPayload = is_array($payload['current_payload']) ? $payload['current_payload'] : null;
        $this->draftPayload = is_array($payload['draft_payload']) ? $payload['draft_payload'] : null;
        $this->currentAggregateVersion = (int) $payload['current_aggregate_version'];
        $this->draftAggregateVersion = isset($payload['draft_aggregate_version'])
            ? (int) $payload['draft_aggregate_version']
            : null;
        $this->draftBaseEventId = isset($payload['draft_base_event_id'])
            ? (string) $payload['draft_base_event_id']
            : null;
        $this->draftBaseAggregateVersion = isset($payload['draft_base_aggregate_version'])
            ? (int) $payload['draft_base_aggregate_version']
            : null;
        $this->draftStaleSince = isset($payload['draft_stale_since'])
            ? (string) $payload['draft_stale_since']
            : null;
        $this->meta = is_array($payload['meta']) ? $payload['meta'] : [];
        $this->status = (string) $payload['status'];
        $this->publishedAt = isset($payload['published_at']) ? (string) $payload['published_at'] : null;
        $this->archivedAt = isset($payload['archived_at']) ? (string) $payload['archived_at'] : null;
        $this->schemaVersion = (int) $payload['schema_version'];
        $this->draftOpenedAfterEventId = isset($payload['draft_opened_after_event_id'])
            ? (string) $payload['draft_opened_after_event_id']
            : null;
        $this->title = isset($payload['title']) ? (string) $payload['title'] : null;
        $this->content = $payload['content'] ?? null;
        $this->lastPublishedEventId = isset($payload['last_published_event_id'])
            ? (string) $payload['last_published_event_id']
            : null;
    }

    private function resetState(): void
    {
        $this->exists = false;
        $this->publicationId = '';
        $this->entityCode = '';
        $this->slug = '';
        $this->currentPayload = null;
        $this->draftPayload = null;
        $this->currentAggregateVersion = 0;
        $this->draftAggregateVersion = null;
        $this->draftBaseEventId = null;
        $this->draftBaseAggregateVersion = null;
        $this->draftStaleSince = null;
        $this->draftOpenedAfterEventId = null;
        $this->meta = [];
        $this->status = PublicationStatus::DRAFT->value;
        $this->publishedAt = null;
        $this->archivedAt = null;
        $this->schemaVersion = 1;
        $this->title = null;
        $this->content = null;
        $this->lastPublishedEventId = null;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @return array<string, mixed>
     */
    private function normalizedReplacementSnapshot(array $snapshot): array
    {
        $normalized = self::normalizeSnapshotState($snapshot, self::snapshotSchemaVersion());
        $nextVersion = $this->version + 1;

        $normalized['publication_id'] = (string) ($snapshot['publication_id'] ?? $this->publicationId);
        $normalized['version'] = $this->version;

        if (! $normalized['exists']) {
            $normalized['current_aggregate_version'] = $nextVersion;
            $normalized['draft_aggregate_version'] = null;

            return $normalized;
        }

        $normalized['current_aggregate_version'] = $nextVersion;
        $normalized['draft_aggregate_version'] = is_array($normalized['draft_payload'])
            ? $nextVersion
            : null;

        return $normalized;
    }
}
