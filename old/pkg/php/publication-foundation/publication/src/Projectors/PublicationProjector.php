<?php

declare(strict_types=1);

namespace Init\Publication\Projectors;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\Releases\Events\DraftConflictResolved;
use Init\Photon\VersionedState\Releases\Events\DraftMarkedStale;
use Init\Photon\VersionedState\Releases\Events\DraftRebased;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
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
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationAggregateHydrator;
use Init\Publication\Support\PublicationCorrectionCache;
use Init\Publication\Support\PublicationPayload;
use Ramsey\Uuid\Uuid;

final class PublicationProjector extends Projector
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationAggregateHydrator $aggregates,
        private readonly PublicationCorrectionCache $corrections,
    ) {}

    /**
     * @param  iterable<Event>  $events
     */
    public function project(iterable $events): void
    {
        app(ProjectorContext::class)->applying(function () use ($events): void {
            /** @var array<string, array{
             *     aggregate: PublicationAggregate,
             *     created_at: CarbonImmutable,
             *     updated_at?: CarbonImmutable
             * }> $states
             */
            $states = [];

            foreach ($events as $event) {
                $publicationId = $this->publicationIdFor($event);

                if ($publicationId === null) {
                    $this->on($event);

                    continue;
                }

                $state = $states[$publicationId] ?? [
                    'aggregate' => new PublicationAggregate,
                    'created_at' => $this->eventTimestamp($event),
                ];

                $state['aggregate']->apply($event);
                $state['updated_at'] = $this->eventTimestamp($event);

                $states[$publicationId] = $state;
            }

            foreach ($states as $publicationId => $state) {
                $this->persistProjection(
                    publicationId: $publicationId,
                    aggregate: $state['aggregate'],
                    createdAt: $state['created_at'],
                    updatedAt: $state['updated_at'] ?? $state['created_at'],
                    draftStaleSince: $state['aggregate']->draftStaleSince() === null
                        ? null
                        : CarbonImmutable::parse($state['aggregate']->draftStaleSince())->utc(),
                );
            }
        });
    }

    protected function applyPublicationCreated(PublicationCreated $event): void
    {
        $this->syncIncrementalProjection($event, $event->publicationId);
    }

    protected function applyPublicationDraftSaved(PublicationDraftSaved $event): void
    {
        $this->syncIncrementalProjection($event, $event->publicationId);
    }

    protected function applyPublicationLivePromoted(PublicationLivePromoted $event): void
    {
        $this->syncIncrementalProjection($event, $event->publicationId);
    }

    protected function applyPublicationDraftDiscarded(PublicationDraftDiscarded $event): void
    {
        $this->syncIncrementalProjection($event, $event->publicationId);
    }

    protected function applyPublicationPublished(PublicationPublished $event): void
    {
        $this->syncIncrementalProjection($event, $event->publicationId);
    }

    protected function applyPublicationArchived(PublicationArchived $event): void
    {
        $this->syncIncrementalProjection($event, $event->publicationId);
    }

    protected function applyPublicationRestored(PublicationRestored $event): void
    {
        $this->syncIncrementalProjection($event, $event->publicationId);
    }

    protected function applyPublicationDeleted(PublicationDeleted $event): void
    {
        $this->deleteProjection($event->publicationId);
    }

    protected function applyPublicationStateRestored(PublicationStateRestored $event): void
    {
        $aggregate = $this->aggregates->loadUpToEvent($event->publicationId, $event->eventId);

        if (! $aggregate->exists()) {
            $this->deleteProjection($event->publicationId);

            return;
        }

        $timestamp = $this->eventTimestamp($event);
        $createdAt = Publication::query()
            ->withReleasePlaceholders()
            ->whereKey($event->publicationId)
            ->value('created_at');

        $this->persistProjection(
            publicationId: $event->publicationId,
            aggregate: $aggregate,
            createdAt: $createdAt === null ? $timestamp : CarbonImmutable::parse((string) $createdAt)->utc(),
            updatedAt: $timestamp,
            draftStaleSince: $aggregate->draftStaleSince() === null
                ? null
                : CarbonImmutable::parse($aggregate->draftStaleSince())->utc(),
        );
    }

    protected function applyPublicationCorrected(PublicationCorrected $event): void
    {
        $this->syncCorrectedProjection($event, $event->publicationId);
    }

    protected function applyDraftMarkedStale(DraftMarkedStale $event): void
    {
        $this->syncResolvedDraftProjection($event, $event->aggregateId);
    }

    protected function applyDraftRebased(DraftRebased $event): void
    {
        $this->syncResolvedDraftProjection($event, $event->aggregateId);
    }

    protected function applyDraftConflictResolved(DraftConflictResolved $event): void
    {
        $this->syncResolvedDraftProjection($event, $event->aggregateId);
    }

    private function syncIncrementalProjection(Event $triggeringEvent, string $publicationId): void
    {
        $timestamp = $this->eventTimestamp($triggeringEvent);
        $aggregateVersion = $this->eventAggregateVersion($triggeringEvent->eventId);
        $existing = Publication::query()
            ->withReleasePlaceholders()
            ->find($publicationId);

        if ($triggeringEvent instanceof PublicationCreated) {
            $draftPayload = PublicationPayload::normalize($triggeringEvent->payload);

            $this->persistProjectionRow(
                publicationId: $publicationId,
                row: [
                    'entity_code' => $triggeringEvent->entityCode,
                    'slug' => $triggeringEvent->slug,
                    'title' => PublicationPayload::title($draftPayload),
                    'content' => $this->encodeJson(PublicationPayload::content($draftPayload)),
                    'status' => 'draft',
                    'current_payload' => null,
                    'draft_payload' => $this->encodeJson($draftPayload),
                    'current_aggregate_version' => $aggregateVersion,
                    'draft_aggregate_version' => $aggregateVersion,
                    'draft_base_event_id' => null,
                    'draft_stale_since' => null,
                    'schema_version' => $triggeringEvent::schemaVersion(),
                    'meta' => $this->encodeJson($draftPayload['meta'] ?? []),
                    'published_at' => null,
                    'archived_at' => null,
                    'updated_at' => $timestamp->toDateTimeString(),
                ],
                createdAt: $existing?->created_at?->toImmutable()->utc() ?? $timestamp,
                existing: $existing,
                previousVisiblePayload: $this->visiblePayloadFromProjection($existing),
                visiblePayload: $draftPayload,
                updatedAt: $timestamp,
            );

            return;
        }

        if ($triggeringEvent instanceof PublicationLivePromoted) {
            $promotedPayload = PublicationPayload::normalize($triggeringEvent->payload);
            $draftPayload = is_array($existing?->draft_payload) ? $existing->draft_payload : null;

            $this->persistProjectionRow(
                publicationId: $publicationId,
                row: [
                    'entity_code' => $triggeringEvent->entityCode,
                    'slug' => $triggeringEvent->slug,
                    'title' => PublicationPayload::title($promotedPayload),
                    'content' => $this->encodeJson(PublicationPayload::content($promotedPayload)),
                    'status' => 'published',
                    'current_payload' => $this->encodeJson($promotedPayload),
                    'draft_payload' => $this->encodeJson($draftPayload),
                    'current_aggregate_version' => $aggregateVersion,
                    'draft_aggregate_version' => $existing?->draft_aggregate_version,
                    'draft_base_event_id' => $existing?->draft_base_event_id,
                    'draft_stale_since' => $existing?->draft_stale_since === null
                        ? null
                        : $this->formatDateTime($existing->draft_stale_since),
                    'schema_version' => max((int) ($existing?->schema_version ?? 0), $triggeringEvent::schemaVersion()),
                    'meta' => $this->encodeJson($promotedPayload['meta'] ?? []),
                    'published_at' => $promotedPayload['published_at'] ?? null,
                    'archived_at' => null,
                    'updated_at' => $timestamp->toDateTimeString(),
                ],
                createdAt: $existing?->created_at?->toImmutable()->utc() ?? $timestamp,
                existing: $existing,
                previousVisiblePayload: $this->visiblePayloadFromProjection($existing),
                visiblePayload: $promotedPayload,
                updatedAt: $timestamp,
            );

            return;
        }

        if ($existing === null) {
            return;
        }

        $createdAt = $existing->created_at->toImmutable()->utc();
        $currentPayload = is_array($existing->current_payload) ? $existing->current_payload : null;
        $draftPayload = is_array($existing->draft_payload) ? $existing->draft_payload : null;

        if ($triggeringEvent instanceof PublicationDraftSaved) {
            $nextDraftPayload = PublicationPayload::normalize($triggeringEvent->payload);
            $visiblePayload = $currentPayload ?? $nextDraftPayload;
            $draftBaseEventId = $currentPayload === null
                ? null
                : ($existing->draft_base_event_id ?? $this->latestPublishedEventId($publicationId));

            $this->persistProjectionRow(
                publicationId: $publicationId,
                row: [
                    'entity_code' => $existing->entity_code,
                    'slug' => $triggeringEvent->slug,
                    'title' => PublicationPayload::title($visiblePayload),
                    'content' => $this->encodeJson(PublicationPayload::content($visiblePayload)),
                    'status' => $currentPayload === null ? 'draft' : $existing->status->value,
                    'current_payload' => $this->encodeJson($currentPayload),
                    'draft_payload' => $this->encodeJson($nextDraftPayload),
                    'current_aggregate_version' => $currentPayload === null ? $aggregateVersion : $existing->current_aggregate_version,
                    'draft_aggregate_version' => $aggregateVersion,
                    'draft_base_event_id' => $draftBaseEventId,
                    'draft_stale_since' => $currentPayload === null ? null : $this->formatDateTime($existing->draft_stale_since),
                    'schema_version' => max((int) $existing->schema_version, $triggeringEvent::schemaVersion()),
                    'meta' => $this->encodeJson(is_array($visiblePayload) ? ($visiblePayload['meta'] ?? []) : []),
                    'published_at' => $this->formatDateTime($existing->published_at),
                    'archived_at' => $this->formatDateTime($existing->archived_at),
                    'updated_at' => $timestamp->toDateTimeString(),
                ],
                createdAt: $createdAt,
                existing: $existing,
                previousVisiblePayload: $this->visiblePayloadFromProjection($existing),
                visiblePayload: $visiblePayload,
                updatedAt: $timestamp,
            );

            return;
        }

        if ($triggeringEvent instanceof PublicationDraftDiscarded) {
            $nextCurrentPayload = $currentPayload;
            $visiblePayload = $nextCurrentPayload;
            $status = $nextCurrentPayload === null ? 'draft' : $existing->status->value;

            $this->persistProjectionRow(
                publicationId: $publicationId,
                row: [
                    'entity_code' => $existing->entity_code,
                    'slug' => $existing->slug,
                    'title' => PublicationPayload::title($visiblePayload),
                    'content' => $this->encodeJson(PublicationPayload::content($visiblePayload)),
                    'status' => $status,
                    'current_payload' => $this->encodeJson($nextCurrentPayload),
                    'draft_payload' => null,
                    'current_aggregate_version' => $aggregateVersion,
                    'draft_aggregate_version' => null,
                    'draft_base_event_id' => null,
                    'draft_stale_since' => null,
                    'schema_version' => max((int) $existing->schema_version, $triggeringEvent::schemaVersion()),
                    'meta' => $this->encodeJson(is_array($visiblePayload) ? ($visiblePayload['meta'] ?? []) : []),
                    'published_at' => $this->formatDateTime($existing->published_at),
                    'archived_at' => $this->formatDateTime($existing->archived_at),
                    'updated_at' => $timestamp->toDateTimeString(),
                ],
                createdAt: $createdAt,
                existing: $existing,
                previousVisiblePayload: $this->visiblePayloadFromProjection($existing),
                visiblePayload: $visiblePayload,
                updatedAt: $timestamp,
            );

            return;
        }

        if ($triggeringEvent instanceof PublicationPublished) {
            $publishedPayload = PublicationPayload::normalize($triggeringEvent->payload);
            $publishedSlug = is_string($triggeringEvent->payload['slug'] ?? null) && $triggeringEvent->payload['slug'] !== ''
                ? $triggeringEvent->payload['slug']
                : $existing->slug;

            $this->persistProjectionRow(
                publicationId: $publicationId,
                row: [
                    'entity_code' => $existing->entity_code,
                    'slug' => $publishedSlug,
                    'title' => PublicationPayload::title($publishedPayload),
                    'content' => $this->encodeJson(PublicationPayload::content($publishedPayload)),
                    'status' => 'published',
                    'current_payload' => $this->encodeJson($publishedPayload),
                    'draft_payload' => null,
                    'current_aggregate_version' => $aggregateVersion,
                    'draft_aggregate_version' => null,
                    'draft_base_event_id' => null,
                    'draft_stale_since' => null,
                    'schema_version' => max((int) $existing->schema_version, $triggeringEvent::schemaVersion()),
                    'meta' => $this->encodeJson($publishedPayload['meta'] ?? []),
                    'published_at' => $publishedPayload['published_at'] ?? null,
                    'archived_at' => null,
                    'updated_at' => $timestamp->toDateTimeString(),
                ],
                createdAt: $createdAt,
                existing: $existing,
                previousVisiblePayload: $this->visiblePayloadFromProjection($existing),
                visiblePayload: $publishedPayload,
                updatedAt: $timestamp,
            );

            return;
        }

        $visiblePayload = $currentPayload ?? $draftPayload;

        if ($triggeringEvent instanceof PublicationArchived) {
            $this->persistProjectionRow(
                publicationId: $publicationId,
                row: [
                    'entity_code' => $existing->entity_code,
                    'slug' => $existing->slug,
                    'title' => PublicationPayload::title($visiblePayload),
                    'content' => $this->encodeJson(PublicationPayload::content($visiblePayload)),
                    'status' => 'archived',
                    'current_payload' => $this->encodeJson($currentPayload),
                    'draft_payload' => $this->encodeJson($draftPayload),
                    'current_aggregate_version' => $aggregateVersion,
                    'draft_aggregate_version' => $existing->draft_aggregate_version,
                    'draft_base_event_id' => $existing->draft_base_event_id,
                    'draft_stale_since' => $this->formatDateTime($existing->draft_stale_since),
                    'schema_version' => max((int) $existing->schema_version, $triggeringEvent::schemaVersion()),
                    'meta' => $this->encodeJson(is_array($visiblePayload) ? ($visiblePayload['meta'] ?? []) : []),
                    'published_at' => $this->formatDateTime($existing->published_at),
                    'archived_at' => $triggeringEvent->archivedAt,
                    'updated_at' => $timestamp->toDateTimeString(),
                ],
                createdAt: $createdAt,
                existing: $existing,
                previousVisiblePayload: $this->visiblePayloadFromProjection($existing),
                visiblePayload: $visiblePayload,
                updatedAt: $timestamp,
            );

            return;
        }

        if ($triggeringEvent instanceof PublicationRestored) {
            $this->persistProjectionRow(
                publicationId: $publicationId,
                row: [
                    'entity_code' => $existing->entity_code,
                    'slug' => $existing->slug,
                    'title' => PublicationPayload::title($visiblePayload),
                    'content' => $this->encodeJson(PublicationPayload::content($visiblePayload)),
                    'status' => $triggeringEvent->restoredStatus,
                    'current_payload' => $this->encodeJson($currentPayload),
                    'draft_payload' => $this->encodeJson($draftPayload),
                    'current_aggregate_version' => $aggregateVersion,
                    'draft_aggregate_version' => $existing->draft_aggregate_version,
                    'draft_base_event_id' => $existing->draft_base_event_id,
                    'draft_stale_since' => $this->formatDateTime($existing->draft_stale_since),
                    'schema_version' => max((int) $existing->schema_version, $triggeringEvent::schemaVersion()),
                    'meta' => $this->encodeJson(is_array($visiblePayload) ? ($visiblePayload['meta'] ?? []) : []),
                    'published_at' => $triggeringEvent->publishedAt,
                    'archived_at' => null,
                    'updated_at' => $timestamp->toDateTimeString(),
                ],
                createdAt: $createdAt,
                existing: $existing,
                previousVisiblePayload: $this->visiblePayloadFromProjection($existing),
                visiblePayload: $visiblePayload,
                updatedAt: $timestamp,
            );
        }
    }

    private function syncCorrectedProjection(Event $triggeringEvent, string $publicationId): void
    {
        $aggregate = $this->corrections->pull($triggeringEvent->eventId)
            ?? $this->aggregates->loadUpToEvent($publicationId, $triggeringEvent->eventId);

        if (! $aggregate->exists()) {
            return;
        }

        $timestamp = $this->eventTimestamp($triggeringEvent);
        $createdAt = Publication::query()
            ->withReleasePlaceholders()
            ->whereKey($publicationId)
            ->value('created_at');
        $this->persistProjection(
            publicationId: $publicationId,
            aggregate: $aggregate,
            createdAt: $createdAt === null ? $timestamp : CarbonImmutable::parse((string) $createdAt)->utc(),
            updatedAt: $timestamp,
            draftStaleSince: $aggregate->draftStaleSince() === null
                ? null
                : CarbonImmutable::parse($aggregate->draftStaleSince())->utc(),
        );
    }

    private function syncResolvedDraftProjection(Event $triggeringEvent, string $publicationId): void
    {
        $aggregate = $this->aggregates->loadUpToEvent($publicationId, $triggeringEvent->eventId);

        if (! $aggregate->exists()) {
            return;
        }

        $timestamp = $this->eventTimestamp($triggeringEvent);
        $createdAt = Publication::query()
            ->withReleasePlaceholders()
            ->whereKey($publicationId)
            ->value('created_at');

        $this->persistProjection(
            publicationId: $publicationId,
            aggregate: $aggregate,
            createdAt: $createdAt === null ? $timestamp : CarbonImmutable::parse((string) $createdAt)->utc(),
            updatedAt: $timestamp,
            draftStaleSince: $aggregate->draftStaleSince() === null
                ? null
                : CarbonImmutable::parse($aggregate->draftStaleSince())->utc(),
        );
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function syncTranslations(string $publicationId, ?array $payload, CarbonImmutable $timestamp): void
    {
        $locales = PublicationPayload::locales($payload);
        $desiredTranslations = collect($locales)->mapWithKeys(function (array $translation, string $locale) use ($publicationId, $timestamp): array {
            return [$locale => [
                'publication_id' => $publicationId,
                'locale' => $locale,
                'title' => $translation['title'],
                'excerpt' => $translation['excerpt'],
                'content' => $this->encodeJson($translation['content']),
                'created_at' => $timestamp->toDateTimeString(),
                'updated_at' => $timestamp->toDateTimeString(),
            ]];
        });

        $existingTranslations = DB::table('publication_translations')
            ->where('publication_id', $publicationId)
            ->get()
            ->keyBy('locale');

        $upserts = [];

        foreach ($desiredTranslations as $locale => $attributes) {
            $existing = $existingTranslations->get($locale);

            if (
                $existing !== null
                && $existing->title === $attributes['title']
                && $existing->excerpt === $attributes['excerpt']
                && $existing->content === $attributes['content']
            ) {
                continue;
            }

            $upserts[] = $attributes;
        }

        if ($upserts !== []) {
            DB::table('publication_translations')->upsert(
                $upserts,
                ['publication_id', 'locale'],
                ['title', 'excerpt', 'content', 'updated_at'],
            );
        }

        $removedLocales = $existingTranslations
            ->keys()
            ->diff($desiredTranslations->keys())
            ->values()
            ->all();

        if ($removedLocales !== []) {
            DB::table('publication_translations')
                ->where('publication_id', $publicationId)
                ->whereIn('locale', $removedLocales)
                ->delete();
        }
    }

    private function persistProjection(
        string $publicationId,
        PublicationAggregate $aggregate,
        CarbonImmutable $createdAt,
        CarbonImmutable $updatedAt,
        ?CarbonImmutable $draftStaleSince,
    ): void {
        $existing = Publication::query()
            ->withReleasePlaceholders()
            ->find($publicationId);

        $this->persistProjectionRow(
            publicationId: $publicationId,
            row: [
                'entity_code' => $aggregate->entityCode(),
                'slug' => $aggregate->slug(),
                'title' => $aggregate->title(),
                'content' => $this->encodeJson($aggregate->content()),
                'status' => $aggregate->status()->value,
                'current_payload' => $this->encodeJson($aggregate->currentPayload()),
                'draft_payload' => $this->encodeJson($aggregate->draftPayload()),
                'current_aggregate_version' => $aggregate->currentAggregateVersion(),
                'draft_aggregate_version' => $aggregate->draftAggregateVersion(),
                'draft_base_event_id' => $aggregate->draftBaseEventId(),
                'draft_stale_since' => $draftStaleSince?->toDateTimeString(),
                'schema_version' => $aggregate->schemaVersion(),
                'meta' => $this->encodeJson($aggregate->meta()),
                'published_at' => $aggregate->publishedAt(),
                'archived_at' => $aggregate->archivedAt(),
                'updated_at' => $updatedAt->toDateTimeString(),
            ],
            createdAt: $createdAt,
            existing: $existing,
            previousVisiblePayload: $this->visiblePayloadFromProjection($existing),
            visiblePayload: $aggregate->visiblePayload(),
            updatedAt: $updatedAt,
        );
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $previousVisiblePayload
     * @param  array<string, mixed>|null  $visiblePayload
     */
    private function persistProjectionRow(
        string $publicationId,
        array $row,
        CarbonImmutable $createdAt,
        ?Publication $existing,
        ?array $previousVisiblePayload,
        ?array $visiblePayload,
        CarbonImmutable $updatedAt,
    ): void {
        if ($existing !== null) {
            DB::table('publications')
                ->where('id', $publicationId)
                ->update($row);
        } else {
            DB::table('publications')->insert([
                'id' => $publicationId,
                'created_at' => $createdAt->toDateTimeString(),
                ...$row,
            ]);
        }

        $this->syncEntityScopeLookup($publicationId, (string) $row['entity_code'], $updatedAt);

        if (
            $existing === null
            || $this->translationPayloadChanged($previousVisiblePayload, $visiblePayload)
        ) {
            $this->syncTranslations($publicationId, $visiblePayload, $updatedAt);
        }
    }

    private function eventTimestamp(Event $event): CarbonImmutable
    {
        return CarbonImmutable::instance(
            Uuid::fromString($event->eventId)->getDateTime()->setTimezone(new \DateTimeZone('UTC')),
        );
    }

    private function eventAggregateVersion(string $eventId): int
    {
        $version = DB::table(EventStore::TABLE)
            ->where('event_id', $eventId)
            ->value('aggregate_version');

        return $version === null ? 0 : (int) $version;
    }

    private function latestPublishedEventId(string $publicationId): ?string
    {
        $eventId = DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->whereNull('release_id')
            ->whereIn('event_type', [PublicationLivePromoted::class, PublicationPublished::class])
            ->orderByDesc('aggregate_version')
            ->orderByDesc('recorded_at')
            ->value('event_id');

        return $eventId === null ? null : (string) $eventId;
    }

    private function syncEntityScopeLookup(string $publicationId, string $entityCode, CarbonImmutable $timestamp): void
    {
        DB::table('publication_entity_scopes')->upsert([
            [
                'publication_id' => $publicationId,
                'entity_code' => $entityCode,
                'created_at' => $timestamp->toDateTimeString(),
                'updated_at' => $timestamp->toDateTimeString(),
            ],
        ], ['publication_id'], ['entity_code', 'updated_at']);
    }

    private function formatDateTime(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance((clone $value)->setTimezone(new \DateTimeZone('UTC')))->toDateTimeString();
        }

        return (string) $value;
    }

    /**
     * @param  array<string, mixed>|null  $previousVisiblePayload
     * @param  array<string, mixed>|null  $nextVisiblePayload
     */
    private function translationPayloadChanged(?array $previousVisiblePayload, ?array $nextVisiblePayload): bool
    {
        return PublicationPayload::locales($previousVisiblePayload) !== PublicationPayload::locales($nextVisiblePayload);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function visiblePayloadFromProjection(?Publication $publication): ?array
    {
        if ($publication === null) {
            return null;
        }

        if (is_array($publication->current_payload)) {
            return $publication->current_payload;
        }

        return is_array($publication->draft_payload) ? $publication->draft_payload : null;
    }

    private function publicationIdFor(Event $event): ?string
    {
        return match (true) {
            $event instanceof PublicationCreated => $event->publicationId,
            $event instanceof PublicationDraftSaved => $event->publicationId,
            $event instanceof PublicationLivePromoted => $event->publicationId,
            $event instanceof PublicationDraftDiscarded => $event->publicationId,
            $event instanceof PublicationPublished => $event->publicationId,
            $event instanceof PublicationArchived => $event->publicationId,
            $event instanceof PublicationRestored => $event->publicationId,
            $event instanceof PublicationDeleted => $event->publicationId,
            $event instanceof PublicationStateRestored => $event->publicationId,
            $event instanceof PublicationCorrected => $event->publicationId,
            $event instanceof DraftMarkedStale => $event->aggregateId,
            $event instanceof DraftRebased => $event->aggregateId,
            $event instanceof DraftConflictResolved => $event->aggregateId,
            default => null,
        };
    }

    private function encodeJson(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function deleteProjection(string $publicationId): void
    {
        DB::table('publication_translations')
            ->where('publication_id', $publicationId)
            ->delete();

        DB::table('publication_entity_scopes')
            ->where('publication_id', $publicationId)
            ->delete();

        DB::table('publications')
            ->where('id', $publicationId)
            ->delete();
    }
}
