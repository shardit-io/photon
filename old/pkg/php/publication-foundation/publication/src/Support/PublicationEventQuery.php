<?php

declare(strict_types=1);

namespace Init\Publication\Support;

use DateTimeImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\Publication as PublicationAggregate;
use Init\Publication\Enums\PublicationStatus;
use Init\Publication\Events\PublicationArchived;
use Init\Publication\Events\PublicationCorrected;
use Init\Publication\Events\PublicationCreated;
use Init\Publication\Events\PublicationDraftSaved;
use Init\Publication\Events\PublicationLivePromoted;
use Init\Publication\Events\PublicationPublished;
use Init\Publication\Events\PublicationRestored;
use Init\Publication\Models\Publication;

final class PublicationEventQuery
{
    public const DEFAULT_HISTORY_ROWS = 50;

    public const HISTORY_ROWS_INCREMENT = 50;

    public const MAX_HISTORY_ROWS = 200;

    /**
     * @var list<class-string>
     */
    public const CORRECTABLE_EVENT_TYPES = [
        PublicationCreated::class,
        PublicationDraftSaved::class,
        PublicationPublished::class,
    ];

    /**
     * @var list<class-string>
     */
    public const RESTORABLE_EVENT_TYPES = [
        PublicationDraftSaved::class,
        PublicationPublished::class,
    ];

    /**
     * @var array<string, list<object>>
     */
    private array $correctableEventsCache = [];

    /**
     * @var array<string, array{payload: array<string, mixed>, slug: string}>
     */
    private array $stateAtEventCache = [];

    public function __construct(
        private readonly PublicationAggregateHydrator $aggregates,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function editorMetadata(Publication $record): array
    {
        $state = $this->editorState($record);
        unset($state['expected_aggregate_version']);

        return $state;
    }

    /**
     * @return array<string, mixed>
     */
    public function editorState(Publication $record, string $surface = 'draft', ?string $releaseId = null): array
    {
        $surface = $this->normalizeSurface($surface);
        $publicationId = (string) $record->getKey();
        $baselineEventId = $surface === 'release'
            ? $this->latestReleaseEventId($publicationId, $releaseId)
            : $this->latestEventId($publicationId);

        return array_filter([
            'expected_aggregate_version' => $this->expectedAggregateVersionForSurface($record, $surface, $releaseId),
            'baseline_event_id' => $baselineEventId,
            'comparison_surface' => $this->comparisonSurfaceForSurface($record, $surface),
            'version_context' => $surface,
            'release_id' => $surface === 'release' ? $releaseId : null,
        ], static fn (mixed $value): bool => $value !== null);
    }

    public function latestAggregateVersion(string $publicationId): int
    {
        $version = $this->liveEventsQuery($publicationId)
            ->orderByDesc('aggregate_version')
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('aggregate_version');

        return is_numeric($version) ? max(0, (int) $version) : 0;
    }

    public function latestEventId(string $publicationId): ?string
    {
        $eventId = $this->liveEventsQuery($publicationId)
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('event_id');

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    public function latestReleaseEventId(string $publicationId, ?string $releaseId): ?string
    {
        $releaseId = is_string($releaseId) ? trim($releaseId) : '';

        if ($releaseId === '') {
            throw new \LogicException('Publication release editor state requires a release id.');
        }

        $eventId = DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->where('release_id', $releaseId)
            ->orderByDesc('aggregate_version')
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('event_id');

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadAtEvent(string $publicationId, string $eventId, string $surface): array
    {
        return $this->stateAtEvent($publicationId, $eventId, $surface)['payload'];
    }

    public function slugAtEvent(string $publicationId, string $eventId): string
    {
        return $this->stateAtEvent($publicationId, $eventId, 'published')['slug'];
    }

    /**
     * @return array{payload: array<string, mixed>, slug: string}
     */
    public function stateAtEvent(string $publicationId, string $eventId, string $surface): array
    {
        $cacheKey = implode('|', [$publicationId, $eventId, $surface]);

        return $this->stateAtEventCache[$cacheKey]
            ??= (function () use ($publicationId, $eventId, $surface): array {
                $surface = $this->normalizeSurface($surface);
                $aggregate = $surface === 'release'
                    ? $this->loadReleaseAggregateUpToEvent($publicationId, $eventId)
                    : $this->aggregates->loadUpToEvent($publicationId, $eventId);

                return [
                    'payload' => PublicationPayload::normalize($this->payloadForSurface(
                        currentPayload: $aggregate->currentPayload(),
                        draftPayload: $aggregate->draftPayload(),
                        releasePayload: null,
                        surface: $surface,
                    )),
                    'slug' => $aggregate->slug(),
                ];
            })();
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadFromRecord(Publication $record, string $surface): array
    {
        return PublicationPayload::normalize($this->payloadForSurface(
            currentPayload: is_array($record->current_payload) ? $record->current_payload : null,
            draftPayload: is_array($record->draft_payload) ? $record->draft_payload : null,
            releasePayload: is_array($record->release_payload) ? ($record->release_payload['payload'] ?? null) : null,
            surface: $surface,
        ));
    }

    /**
     * @return array{record:?Publication, editor_state:array<string, mixed>, unavailable:bool}
     */
    public function editorAsOf(string $publicationId, DateTimeImmutable $timestamp): array
    {
        $aggregate = $this->aggregates->loadAsOf($publicationId, $timestamp);

        if ($aggregate->version() === 0) {
            return [
                'record' => null,
                'editor_state' => [],
                'unavailable' => true,
            ];
        }

        return [
            'record' => $this->historicalRecord($publicationId, $aggregate),
            'editor_state' => [
                'expected_aggregate_version' => $aggregate->draftAggregateVersion()
                    ?? $aggregate->currentAggregateVersion()
                    ?? $aggregate->version(),
                'baseline_event_id' => $this->latestEventIdAtOrBefore($publicationId, $timestamp),
                'comparison_surface' => $aggregate->draftPayload() !== null ? 'draft' : 'published',
                'version_context' => 'draft',
                'as_of' => $timestamp->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z'),
            ],
            'unavailable' => false,
        ];
    }

    /**
     * @return list<object>
     */
    public function divergentEventRows(string $publicationId, string $baselineEventId, ?int $limit = null): array
    {
        $baseline = DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->where('event_id', $baselineEventId)
            ->first(['recorded_at', 'event_id', 'release_id']);

        if ($baseline === null || ! isset($baseline->recorded_at, $baseline->event_id)) {
            return [];
        }

        $query = DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->where(function ($query) use ($baseline): void {
                $query
                    ->where('recorded_at', '>', $baseline->recorded_at)
                    ->orWhere(function ($sameMoment) use ($baseline): void {
                        $sameMoment
                            ->where('recorded_at', '=', $baseline->recorded_at)
                            ->where('event_id', '>', $baseline->event_id);
                    });
            })
            ->when(
                ($baseline->release_id ?? null) === null,
                static fn (Builder $query): Builder => $query->whereNull('release_id'),
                static fn (Builder $query): Builder => $query->where('release_id', (string) $baseline->release_id),
            )
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id');

        if (is_int($limit)) {
            $query->limit($limit);
        }

        return $query
            ->get(['event_id', 'event_type', 'aggregate_version', 'metadata'])
            ->all();
    }

    /**
     * @return list<object>
     */
    public function correctableEvents(string $publicationId, ?string $search = null, int $limit = 50): array
    {
        $search = is_string($search) ? trim($search) : null;

        if ($search === null || $search === '') {
            return $this->correctableEventsCache[$publicationId]
                ??= $this->correctableEventsQuery($publicationId)
                    ->limit($limit)
                    ->get(['event_id', 'event_type', 'aggregate_version'])
                    ->all();
        }

        return $this->correctableEventsQuery($publicationId, $search)
            ->limit($limit)
            ->get(['event_id', 'event_type', 'aggregate_version'])
            ->all();
    }

    public function correctionTarget(string $publicationId, string $eventId): ?object
    {
        return DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->whereNull('release_id')
            ->where('event_id', $eventId)
            ->first(['event_id', 'event_type', 'aggregate_version']);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function historyRows(string $publicationId, ?int $limit = null): array
    {
        $limit = $this->normalizeHistoryLimit($limit);
        $query = $this->liveEventsQuery($publicationId)
            ->orderByDesc('aggregate_version')
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id');

        if ($limit > 0) {
            $query->limit($limit);
        }

        $rows = $query->get([
            'event_id',
            'event_type',
            'aggregate_version',
            'metadata',
            'payload',
            'recorded_at',
        ]);
        $publication = Publication::liveQuery()->find($publicationId);
        $decodedRows = [];
        $correctedEventIds = [];

        foreach ($rows as $row) {
            $metadata = $this->decodeMetadata($row->metadata ?? null);
            $correctedEventId = $metadata['corrects_event_id'] ?? null;
            $decodedPayload = $this->decodePayload($row->payload ?? null);

            $decodedRows[] = [
                'event_id' => (string) $row->event_id,
                'event_type' => (string) $row->event_type,
                'aggregate_version' => (int) $row->aggregate_version,
                'recorded_at' => (string) $row->recorded_at,
                'metadata' => $metadata,
                'payload' => $decodedPayload,
            ];

            if (is_string($correctedEventId) && $correctedEventId !== '') {
                $correctedEventIds[$correctedEventId] = true;
            }
        }

        $conflictingRevisionSlugs = $this->conflictingRevisionSlugs(
            $publicationId,
            is_string($publication?->entity_code) ? $publication->entity_code : '',
            $decodedRows,
            $correctedEventIds,
        );

        return collect($decodedRows)
            ->map(fn (array $row): array => $this->mapHistoryRow(
                publicationId: $publicationId,
                row: $row,
                publicationExists: $publication !== null,
                entityCode: is_string($publication?->entity_code) ? $publication->entity_code : '',
                status: $publication?->status instanceof PublicationStatus ? $publication->status : null,
                correctedEventIds: $correctedEventIds,
                conflictingRevisionSlugs: $conflictingRevisionSlugs,
            ))
            ->all();
    }

    public function historyCount(string $publicationId): int
    {
        return DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->whereNull('release_id')
            ->count();
    }

    /**
     * @return array{is_restorable: bool, restore_surface: ?string, restore_block_reason: ?string, payload: array<string, mixed>|null, slug: ?string}
     */
    public function restoreAvailability(
        string $publicationId,
        string $eventId,
        ?PublicationAggregate $aggregate = null,
    ): array {
        $row = DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->whereNull('release_id')
            ->where('event_id', $eventId)
            ->first([
                'event_id',
                'event_type',
                'aggregate_version',
                'metadata',
                'payload',
            ]);

        if ($row === null) {
            return [
                'is_restorable' => false,
                'restore_surface' => null,
                'restore_block_reason' => sprintf('Publication event [%s] is not a restorable revision.', $eventId),
                'payload' => null,
                'slug' => null,
            ];
        }

        $aggregate ??= $this->aggregates->load($publicationId);
        $entityCode = $aggregate->exists() ? $aggregate->entityCode() : '';
        $status = $aggregate->exists() ? $aggregate->status() : null;
        $decodedRow = [
            'event_id' => (string) $row->event_id,
            'event_type' => (string) $row->event_type,
            'aggregate_version' => (int) $row->aggregate_version,
            'recorded_at' => '',
            'metadata' => $this->decodeMetadata($row->metadata ?? null),
            'payload' => $this->decodePayload($row->payload ?? null),
        ];
        $correctedEventId = (string) $row->event_id;
        $isCorrectedTarget = $this->hasCorrectionForEvent($publicationId, $correctedEventId);

        return $this->restoreAvailabilityForRow(
            publicationId: $publicationId,
            row: $decodedRow,
            publicationExists: $aggregate->exists(),
            entityCode: $entityCode,
            status: $status,
            isCorrectedTarget: $isCorrectedTarget,
            conflictingRevisionSlugs: $this->conflictingRevisionSlugs(
                $publicationId,
                $entityCode,
                [$decodedRow],
                $isCorrectedTarget ? [$correctedEventId => true] : [],
            ),
        );
    }

    /**
     * @return array{event_id: string, event_type: class-string, aggregate_version: int, surface: string, payload: array<string, mixed>, slug: string}|null
     */
    public function restorableRevision(string $publicationId, string $eventId): ?array
    {
        $row = DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->whereNull('release_id')
            ->where('event_id', $eventId)
            ->first([
                'event_id',
                'event_type',
                'aggregate_version',
            ]);

        if ($row === null) {
            return null;
        }

        $aggregate = $this->aggregates->load($publicationId);
        $availability = $this->restoreAvailability($publicationId, $eventId, $aggregate);

        if (! $availability['is_restorable']) {
            return null;
        }

        return [
            'event_id' => (string) $row->event_id,
            'event_type' => (string) $row->event_type,
            'aggregate_version' => (int) $row->aggregate_version,
            'surface' => (string) $availability['restore_surface'],
            'payload' => $availability['payload'] ?? [],
            'slug' => $availability['slug'] ?? '',
        ];
    }

    public function comparisonSurfaceForRecord(Publication $record): string
    {
        return is_array($record->draft_payload) ? 'draft' : 'published';
    }

    /**
     * @param  array<string, mixed>|null  $currentPayload
     * @param  array<string, mixed>|null  $draftPayload
     * @param  array<string, mixed>|null  $releasePayload
     * @return array<string, mixed>
     */
    private function payloadForSurface(?array $currentPayload, ?array $draftPayload, ?array $releasePayload, string $surface): array
    {
        return match ($this->normalizeSurface($surface)) {
            'draft' => $draftPayload ?? $currentPayload ?? [],
            'release' => $releasePayload ?? $draftPayload ?? $currentPayload ?? [],
            default => $currentPayload ?? $draftPayload ?? [],
        };
    }

    private function expectedAggregateVersionForSurface(Publication $record, string $surface, ?string $releaseId): int
    {
        return match ($surface) {
            'current' => $this->recordVersion($record, ['current_aggregate_version', 'version', 'aggregate_version']),
            'release' => $this->releaseAggregateVersion((string) $record->getKey(), $releaseId),
            default => $this->recordVersion($record, ['draft_aggregate_version', 'current_aggregate_version', 'version', 'aggregate_version']),
        };
    }

    private function comparisonSurfaceForSurface(Publication $record, string $surface): string
    {
        return match ($surface) {
            'current' => 'published',
            'release' => 'release',
            default => $this->comparisonSurfaceForRecord($record),
        };
    }

    private function releaseAggregateVersion(string $publicationId, ?string $releaseId): int
    {
        $releaseId = is_string($releaseId) ? trim($releaseId) : '';

        if ($releaseId === '') {
            throw new \LogicException('Publication release editor state requires a release id.');
        }

        $version = DB::table('release_aggregate_versions')
            ->where('release_id', $releaseId)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->value('version');

        return is_numeric($version) ? max(0, (int) $version) : 0;
    }

    /**
     * @param  list<string>  $columns
     */
    private function recordVersion(Publication $record, array $columns): int
    {
        foreach ($columns as $column) {
            $value = $record->getAttribute($column);

            if (is_numeric($value)) {
                return max(0, (int) $value);
            }
        }

        return 0;
    }

    private function normalizeSurface(string $surface): string
    {
        return match ($surface) {
            'current', 'published' => 'current',
            'release' => 'release',
            default => 'draft',
        };
    }

    private function loadReleaseAggregateUpToEvent(string $publicationId, string $eventId): PublicationAggregate
    {
        $row = DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->where('event_id', $eventId)
            ->first(['release_id']);

        $releaseId = is_string($row?->release_id) ? $row->release_id : null;

        if ($releaseId === null) {
            return $this->aggregates->loadUpToEvent($publicationId, $eventId);
        }

        $aggregate = $this->aggregates->load($publicationId);

        foreach ($this->eventsForRelease($releaseId, $publicationId) as $event) {
            $aggregate->apply($event);

            if ($event->eventId === $eventId) {
                break;
            }
        }

        return $aggregate;
    }

    private function eventsForRelease(string $releaseId, string $publicationId): iterable
    {
        return app(EventStore::class)->loadReleaseStream($releaseId, PublicationAggregate::TYPE, $publicationId);
    }

    private function normalizeHistoryLimit(?int $limit): int
    {
        if (! is_int($limit) || $limit <= 0) {
            return self::DEFAULT_HISTORY_ROWS;
        }

        return min($limit, self::MAX_HISTORY_ROWS);
    }

    private function correctableEventsQuery(string $publicationId, ?string $search = null): Builder
    {
        $query = $this->liveEventsQuery($publicationId)
            ->whereIn('event_type', self::CORRECTABLE_EVENT_TYPES)
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id');

        if ($search === null || $search === '') {
            return $query;
        }

        $needle = mb_strtolower($search);
        $matchingTypes = collect(self::CORRECTABLE_EVENT_TYPES)
            ->filter(static function (string $eventType) use ($needle): bool {
                return str_contains(mb_strtolower(self::labelForHistoryEvent($eventType)), $needle);
            })
            ->values()
            ->all();

        $query->where(function (Builder $scopedQuery) use ($search, $matchingTypes): void {
            $scopedQuery->where('event_id', 'like', '%'.$search.'%');

            if ($matchingTypes !== []) {
                $scopedQuery->orWhereIn('event_type', $matchingTypes);
            }

            if (ctype_digit($search)) {
                $scopedQuery->orWhere('aggregate_version', '=', (int) $search);
            }
        });

        return $query;
    }

    public static function labelForHistoryEvent(string $eventType): string
    {
        return match ($eventType) {
            PublicationArchived::class => 'Archived',
            PublicationCreated::class => 'Created',
            PublicationDraftSaved::class => 'Draft Saved',
            PublicationLivePromoted::class => 'Promoted from Release',
            PublicationPublished::class => 'Published',
            PublicationCorrected::class => 'Corrected',
            PublicationRestored::class => 'Restored',
            default => class_basename($eventType),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function mapHistoryRow(
        string $publicationId,
        array $row,
        bool $publicationExists,
        string $entityCode,
        ?PublicationStatus $status,
        array $correctedEventIds,
        array $conflictingRevisionSlugs,
    ): array {
        $metadata = $row['metadata'];
        $eventType = $row['event_type'];
        $eventId = $row['event_id'];
        $correctedEventId = $metadata['corrects_event_id'] ?? null;
        $restoredFrom = $metadata['restored_from'] ?? null;
        $isCorrectedTarget = isset($correctedEventIds[$eventId]);
        $availability = $this->restoreAvailabilityForRow(
            publicationId: $publicationId,
            row: $row,
            publicationExists: $publicationExists,
            entityCode: $entityCode,
            status: $status,
            isCorrectedTarget: $isCorrectedTarget,
            conflictingRevisionSlugs: $conflictingRevisionSlugs,
        );

        return [
            'key' => $eventId,
            'event_id' => $eventId,
            'event_type' => $eventType,
            'label' => self::labelForHistoryEvent($eventType),
            'aggregate_version' => $row['aggregate_version'],
            'recorded_at' => $row['recorded_at'],
            'actor' => $this->actorLabelFromMetadata($metadata),
            'is_correction' => (bool) ($metadata['is_correction'] ?? false),
            'corrects_event_id' => is_string($correctedEventId) && $correctedEventId !== '' ? $correctedEventId : null,
            'is_corrected_target' => $isCorrectedTarget,
            'restored_from' => is_string($restoredFrom) && $restoredFrom !== '' ? $restoredFrom : null,
            'restore_surface' => $availability['restore_surface'],
            'restore_block_reason' => $availability['restore_block_reason'],
            'is_restorable' => $availability['is_restorable'],
        ];
    }

    /**
     * @param  array{event_id: string, event_type: class-string, aggregate_version: int, recorded_at: string, metadata: array<string, mixed>, payload: array<string, mixed>}  $row
     * @param  array<string, bool>  $conflictingRevisionSlugs
     * @return array{is_restorable: bool, restore_surface: ?string, restore_block_reason: ?string, payload: array<string, mixed>|null, slug: ?string}
     */
    private function restoreAvailabilityForRow(
        string $publicationId,
        array $row,
        bool $publicationExists,
        string $entityCode,
        ?PublicationStatus $status,
        bool $isCorrectedTarget,
        array $conflictingRevisionSlugs,
    ): array {
        $eventId = $row['event_id'];
        $eventType = $row['event_type'];

        if (! $publicationExists) {
            return [
                'is_restorable' => false,
                'restore_surface' => null,
                'restore_block_reason' => sprintf('Cannot restore a revision for missing publication [%s].', $publicationId),
                'payload' => null,
                'slug' => null,
            ];
        }

        if (! in_array($eventType, self::RESTORABLE_EVENT_TYPES, true)) {
            return [
                'is_restorable' => false,
                'restore_surface' => null,
                'restore_block_reason' => sprintf('Publication event [%s] is not a restorable revision.', $eventId),
                'payload' => null,
                'slug' => null,
            ];
        }

        if ($status === PublicationStatus::ARCHIVED) {
            return [
                'is_restorable' => false,
                'restore_surface' => null,
                'restore_block_reason' => 'Archived publications must be restored before replaying a revision.',
                'payload' => null,
                'slug' => null,
            ];
        }

        if ($isCorrectedTarget) {
            return [
                'is_restorable' => false,
                'restore_surface' => null,
                'restore_block_reason' => sprintf('Publication event [%s] is not a restorable revision.', $eventId),
                'payload' => null,
                'slug' => null,
            ];
        }

        $surface = $this->surfaceForEventType($eventType);
        $eventPayload = $row['payload'];
        $payload = PublicationPayload::normalize((array) ($eventPayload['payload'] ?? []));

        try {
            PublicationPayload::assertProjectable($payload);
        } catch (\LogicException $exception) {
            return [
                'is_restorable' => false,
                'restore_surface' => null,
                'restore_block_reason' => $exception->getMessage(),
                'payload' => null,
                'slug' => null,
            ];
        }

        $slug = $this->restoreCandidateSlug($publicationId, $row, $surface) ?? '';

        if ($surface === 'draft') {
            if ($slug === '') {
                return [
                    'is_restorable' => false,
                    'restore_surface' => null,
                    'restore_block_reason' => sprintf('Publication event [%s] is not a restorable revision.', $eventId),
                    'payload' => null,
                    'slug' => null,
                ];
            }

            if (isset($conflictingRevisionSlugs[$slug])) {
                return [
                    'is_restorable' => false,
                    'restore_surface' => null,
                    'restore_block_reason' => sprintf(
                        'Publication slug [%s] is already used for entity [%s].',
                        $slug,
                        $entityCode,
                    ),
                    'payload' => null,
                    'slug' => $slug,
                ];
            }
        } elseif ($slug !== '' && isset($conflictingRevisionSlugs[$slug])) {
            return [
                'is_restorable' => false,
                'restore_surface' => null,
                'restore_block_reason' => sprintf(
                    'Publication slug [%s] is already used for entity [%s].',
                    $slug,
                    $entityCode,
                ),
                'payload' => null,
                'slug' => $slug,
            ];
        }

        return [
            'is_restorable' => true,
            'restore_surface' => $surface,
            'restore_block_reason' => null,
            'payload' => $payload,
            'slug' => $slug,
        ];
    }

    /**
     * @param  list<array{event_id: string, event_type: class-string, aggregate_version: int, recorded_at: string, metadata: array<string, mixed>, payload: array<string, mixed>}>  $rows
     * @param  array<string, bool>  $correctedEventIds
     * @return array<string, bool>
     */
    private function conflictingRevisionSlugs(
        string $publicationId,
        string $entityCode,
        array $rows,
        array $correctedEventIds,
    ): array {
        if ($entityCode === '') {
            return [];
        }

        $candidateSlugs = collect($rows)
            ->filter(fn (array $row): bool => in_array($row['event_type'], self::RESTORABLE_EVENT_TYPES, true))
            ->reject(fn (array $row): bool => isset($correctedEventIds[$row['event_id']]))
            ->map(fn (array $row): ?string => $this->restoreCandidateSlug($publicationId, $row))
            ->filter(fn (?string $slug): bool => is_string($slug) && $slug !== '')
            ->unique()
            ->values()
            ->all();

        if ($candidateSlugs === []) {
            return [];
        }

        return Publication::liveQuery()
            ->where('entity_code', $entityCode)
            ->whereKeyNot($publicationId)
            ->whereIn('slug', $candidateSlugs)
            ->pluck('slug')
            ->mapWithKeys(fn (string $slug): array => [$slug => true])
            ->all();
    }

    /**
     * @param  array{event_id: string, event_type: class-string, aggregate_version: int, recorded_at: string, metadata: array<string, mixed>, payload: array<string, mixed>}  $row
     */
    private function restoreCandidateSlug(string $publicationId, array $row, ?string $surface = null): ?string
    {
        $eventPayload = $row['payload'];
        $slug = is_string($eventPayload['slug'] ?? null) ? $eventPayload['slug'] : '';
        $surface ??= $this->surfaceForEventType($row['event_type']);

        if ($slug !== '') {
            return $slug;
        }

        if ($surface !== 'published') {
            return null;
        }

        $historicalSlug = $this->stateAtEvent($publicationId, $row['event_id'], $surface)['slug'];

        return $historicalSlug !== '' ? $historicalSlug : null;
    }

    private function hasCorrectionForEvent(string $publicationId, string $eventId): bool
    {
        return DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->whereNull('release_id')
            ->where('event_type', PublicationCorrected::class)
            ->whereRaw("metadata ->> 'corrects_event_id' = ?", [$eventId])
            ->exists();
    }

    private function latestEventIdAtOrBefore(string $publicationId, DateTimeImmutable $timestamp): ?string
    {
        $eventId = DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->whereNull('release_id')
            ->where('effective_at', '<=', $timestamp->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'))
            ->orderByDesc('aggregate_version')
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('event_id');

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    private function historicalRecord(string $publicationId, PublicationAggregate $aggregate): Publication
    {
        $record = Publication::query()
            ->withReleasePlaceholders()
            ->find($publicationId) ?? new Publication;

        $record->forceFill([
            'id' => $publicationId,
            'entity_code' => $aggregate->entityCode(),
            'slug' => $aggregate->slug(),
            'status' => $aggregate->status()->value,
            'current_payload' => $aggregate->currentPayload(),
            'draft_payload' => $aggregate->draftPayload(),
            'release_payload' => null,
            'current_aggregate_version' => $aggregate->currentAggregateVersion(),
            'draft_aggregate_version' => $aggregate->draftAggregateVersion(),
            'draft_base_event_id' => $aggregate->draftBaseEventId(),
            'draft_stale_since' => $aggregate->draftStaleSince(),
            'schema_version' => $aggregate->schemaVersion(),
            'meta' => $aggregate->meta(),
            'published_at' => $aggregate->publishedAt(),
            'archived_at' => $aggregate->archivedAt(),
            'title' => PublicationPayload::title($aggregate->visiblePayload()),
            'content' => PublicationPayload::content($aggregate->visiblePayload()),
        ]);
        $record->exists = true;

        return $record;
    }

    private function liveEventsQuery(string $publicationId): Builder
    {
        return DB::table(EventStore::TABLE)
            ->where('aggregate_type', PublicationAggregate::TYPE)
            ->where('aggregate_id', $publicationId)
            ->whereNull('release_id');
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeMetadata(mixed $rawMetadata): array
    {
        if (! is_string($rawMetadata) || $rawMetadata === '') {
            return [];
        }

        $decoded = json_decode($rawMetadata, true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodePayload(mixed $rawPayload): array
    {
        if (! is_string($rawPayload) || $rawPayload === '') {
            return [];
        }

        $decoded = json_decode($rawPayload, true);

        return is_array($decoded) ? $decoded : [];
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

        if (is_array($decoded) && is_string($decoded['label'] ?? null) && $decoded['label'] !== '') {
            return $decoded['label'];
        }

        if (str_contains($actor, '|')) {
            return trim((string) str($actor)->after('|'));
        }

        return $actor;
    }

    private function surfaceForEventType(string $eventType): string
    {
        return in_array($eventType, [PublicationLivePromoted::class, PublicationPublished::class], true)
            ? 'published'
            : 'draft';
    }
}
