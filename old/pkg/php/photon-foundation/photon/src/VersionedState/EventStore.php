<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use DateTimeImmutable;
use DateTimeZone;
use Generator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\Jobs\DrainEventOutbox;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\History\OrderedEventRowSource;
use Init\Photon\VersionedState\Operations\InverseEventDescriptor;
use Init\Photon\VersionedState\Operations\OperationInverseRegistry;
use Init\Photon\VersionedState\Pii\PiiSubjectEventIndex;
use Init\Photon\VersionedState\Releases\Events\ReleaseCancelled;
use Init\Photon\VersionedState\Releases\Events\ReleaseCreated;
use Init\Photon\VersionedState\Releases\Events\ReleasePublished;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\Metrics;
use Init\Photon\VersionedState\Telemetry\NullMetrics;
use Init\Photon\VersionedState\Telemetry\NullTracer;
use Init\Photon\VersionedState\Telemetry\SpanNames;
use Init\Photon\VersionedState\Telemetry\Tracer;
use Init\Photon\VersionedState\Temporal\WorkflowContext;

/**
 * Persists immutable events to photon_events with optimistic concurrency.
 *
 * append() runs inside a DB::transaction so the per-aggregate row lock
 * (SELECT … FOR UPDATE on the latest aggregate row, plus pg_advisory_xact_lock
 * to cover first-write contention) is released atomically with the insert.
 *
 * Stored aggregate_version semantics: the first regular event for an aggregate
 * is persisted at version=1 (matching slice #4's Aggregate counter). Events
 * implementing DoesNotIncrementAggregateVersion (corrections, internal,
 * CRDT-body) reuse the previous version; Command::expectedAggregateVersion=0
 * means "expect an empty stream", per the slice #4 Command docblock.
 *
 * Hashtext collision note: pg_advisory_xact_lock(hashtext($key)) collapses to
 * a 32-bit int; two unrelated aggregates whose composite keys hash to the
 * same bucket will serialize their first-write attempts. This is a benign
 * v1 trade-off — the FOR UPDATE row lock handles the existing-row case via
 * actual row identity, so collisions only widen the first-write critical
 * section. If first-write hot-spotting becomes measurable, switch to
 * pg_advisory_xact_lock(int4, int4) with split CRC32 keys or move to a
 * dedicated aggregate_locks table.
 */
final class EventStore
{
    public const TABLE = 'photon_events';

    private readonly Tracer $tracer;

    private readonly Metrics $metrics;

    private readonly AsyncProjectorRegistry $asyncProjectors;

    private readonly ?OrderedEventRowSource $rows;

    private readonly ?PartitionManager $partitions;

    private readonly SnapshotMaterializer $snapshotMaterializer;

    private readonly SnapshotHistoryLoader $snapshotHistoryLoader;

    private readonly SnapshotCandidateStore $snapshotCandidates;

    /**
     * @var array<string, array{status:string}>
     */
    private array $stagedReleaseProjectionCache = [];

    private bool $stagedReleaseProjectionCacheBoundToTransaction = false;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Serializer $serializer,
        private readonly StoredEventHydrator $storedEventHydrator,
        private readonly ProjectorRegistry $projectors,
        private readonly ProjectorContext $projectorContext,
        private readonly ReleaseAggregateVersionStore $releaseVersions,
        private readonly SnapshotStore $snapshots,
        private readonly AggregateRegistry $aggregates,
        private readonly CausationContext $causation,
        private readonly OperationInverseRegistry $operationInverses,
        private readonly PersistedEventSagaStarter $sagaStarts,
        private readonly int $snapshotThreshold = 100,
        ?Tracer $tracer = null,
        ?Metrics $metrics = null,
        ?AsyncProjectorRegistry $asyncProjectors = null,
        ?OrderedEventRowSource $rows = null,
        ?PartitionManager $partitions = null,
        ?SnapshotMaterializer $snapshotMaterializer = null,
        ?SnapshotHistoryLoader $snapshotHistoryLoader = null,
        ?SnapshotCandidateStore $snapshotCandidates = null,
        private readonly ?PiiSubjectEventIndex $piiSubjectEventIndex = null,
    ) {
        $this->tracer = $tracer ?? new NullTracer;
        $this->metrics = $metrics ?? new NullMetrics;
        $this->asyncProjectors = $asyncProjectors ?? new AsyncProjectorRegistry;
        $this->rows = $rows;
        $this->partitions = $partitions;
        $this->snapshotHistoryLoader = $snapshotHistoryLoader ?? new SnapshotHistoryLoader(
            $db,
            $snapshots,
            $rows,
        );
        $this->snapshotCandidates = $snapshotCandidates ?? new SnapshotCandidateStore($db);
        $this->snapshotMaterializer = $snapshotMaterializer ?? new SnapshotMaterializer(
            $db,
            $snapshots,
            $aggregates,
            $storedEventHydrator,
            $this->snapshotHistoryLoader,
            $this->snapshotCandidates,
        );
    }

    public function append(
        Event $event,
        string $aggregateType,
        string $aggregateId,
        ?int $expectedAggregateVersion,
        ?AppendContext $context = null,
    ): void {
        $ambientOperationId = WorkflowContext::current()?->operationId;
        $contextOperationId = $context?->operationId;
        $context = new AppendContext(
            releaseId: $context?->releaseId,
            operationId: $contextOperationId ?? $ambientOperationId,
            effectiveAt: $context?->effectiveAt,
            recordedAt: $context?->recordedAt,
        );

        $this->tracer->span(
            SpanNames::EVENT_STORE_APPEND,
            [
                'aggregate.type' => $aggregateType,
                'aggregate.id' => $aggregateId,
                'event.class' => $event::class,
            ],
            fn () => $this->doAppend($event, $aggregateType, $aggregateId, $expectedAggregateVersion, $context),
        );
    }

    private function doAppend(
        Event $event,
        string $aggregateType,
        string $aggregateId,
        ?int $expectedAggregateVersion,
        AppendContext $context,
    ): void {
        $this->resetStagedReleaseProjectionCacheIfOutsideTransaction();
        $this->bindStagedReleaseProjectionCacheToCurrentTransaction();
        $start = hrtime(true);
        $outcome = 'ok';
        $queuedOutboxDrain = false;
        $aggregateClass = $this->aggregates->classFor($aggregateType);
        $this->assertAggregateIdContract($aggregateClass, $aggregateId);
        try {
            $this->connection()->transaction(function () use ($event, $aggregateType, $aggregateId, $expectedAggregateVersion, $context, &$queuedOutboxDrain, $aggregateClass): void {
                $this->bindStagedReleaseProjectionCacheToCurrentTransaction();
                $this->assertReleaseAcceptsStagedEvents($context);
                $this->assertExpectedAggregateVersionContract(
                    $aggregateType,
                    $aggregateId,
                    $aggregateClass,
                    $expectedAggregateVersion,
                );

                $previousVersion = $context->releaseId === null
                    ? $this->lockAndReadVersion($aggregateType, $aggregateId)
                    : $this->releaseVersions->lockAndReadVersion($context->releaseId, $aggregateType, $aggregateId);
                $this->lockReleaseProjectionRow($aggregateType, $aggregateId, $event);

                if ($expectedAggregateVersion !== null && $expectedAggregateVersion !== $previousVersion) {
                    throw ConcurrencyException::between($aggregateType, $aggregateId, $expectedAggregateVersion, $previousVersion);
                }

                $event = $this->normalizeCorrectionMetadata($event);
                $event = $this->enrichWithCausation($event);
                $event = $this->enrichWithOperationInverses(
                    $event,
                    $aggregateType,
                    $aggregateId,
                    $previousVersion,
                    $context,
                );

                $bumpsLiveAggregateVersion = $context->releaseId === null
                    && ! ($event instanceof DoesNotIncrementAggregateVersion);
                $nextVersion = $event instanceof DoesNotIncrementAggregateVersion
                    ? $previousVersion
                    : $previousVersion + 1;

                $envelope = $this->serializer->toArray($event);
                $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
                $effectiveAt = $context->effectiveAt ?? $now;
                $recordedAt = $context->recordedAt ?? $now;
                $this->partitions?->assertMonthWritable($recordedAt);
                $appendOrder = $this->reserveAppendOrder();

                $this->connection()->table(self::TABLE)->insert([
                    'event_id' => $event->eventId,
                    'append_order' => $appendOrder,
                    'aggregate_type' => $aggregateType,
                    'aggregate_id' => $aggregateId,
                    'aggregate_version' => $nextVersion,
                    'event_type' => (string) $envelope['event_type'],
                    'schema_version' => (int) $envelope['schema_version'],
                    'payload' => $this->encodeJson($envelope['payload'] ?? []),
                    'metadata' => $this->encodeJson($envelope['metadata'] ?? []),
                    'parent_event_id' => $event->metadata->parentEventId,
                    'release_id' => $context->releaseId,
                    'operation_id' => $context->operationId,
                    'correlation_id' => $event->metadata->correlationId,
                    'effective_at' => $this->formatTimestamp($effectiveAt),
                    'recorded_at' => $this->formatTimestamp($recordedAt),
                    'bumps_aggregate_version' => $bumpsLiveAggregateVersion,
                ]);
                $this->piiSubjectEventIndex?->indexEvent($event, new StoredEventEnvelope(
                    eventId: $event->eventId,
                    aggregateType: $aggregateType,
                    aggregateId: $aggregateId,
                    aggregateVersion: $nextVersion,
                    eventType: (string) $envelope['event_type'],
                    schemaVersion: (int) $envelope['schema_version'],
                    payload: is_array($envelope['payload'] ?? null) ? $envelope['payload'] : [],
                    metadata: is_array($envelope['metadata'] ?? null) ? $envelope['metadata'] : [],
                    parentEventId: $event->metadata->parentEventId,
                    releaseId: $context->releaseId,
                    operationId: $context->operationId,
                    correlationId: $event->metadata->correlationId,
                    effectiveAt: $effectiveAt,
                    recordedAt: $recordedAt,
                    appendOrder: $appendOrder,
                    bumpsAggregateVersion: $bumpsLiveAggregateVersion,
                ));
                $this->connection()->table('photon_event_write_guards')->insert(
                    $this->guardRowPayload(
                        eventId: $event->eventId,
                        appendOrder: $appendOrder,
                        aggregateType: $aggregateType,
                        aggregateId: $aggregateId,
                        aggregateVersion: $nextVersion,
                        bumpsAggregateVersion: $bumpsLiveAggregateVersion,
                        timestamp: $now,
                    ),
                );

                $this->sagaStarts->capture(
                    $event,
                    $aggregateType,
                    $aggregateId,
                    $nextVersion,
                    $context->operationId,
                );

                // Push the just-appended event id onto CausationContext so the next
                // event appended in the same command scope picks it up as
                // causation_id. No-op outside a command scope.
                $this->causation->recordAppendedEvent($event->eventId);

                // Synchronous projector dispatch — runs inside the same DB::transaction
                // and the same pg_advisory_xact_lock as the INSERT, so a projector
                // throw rolls back BOTH the event row and any projection writes.
                $dispatch = new ProjectorDispatchContext(
                    releaseId: $context->releaseId,
                    aggregateType: $aggregateType,
                    aggregateId: $aggregateId,
                    aggregateVersion: $nextVersion,
                    recordedAt: $recordedAt,
                );

                $queuedOutboxDrain = $this->enqueueAsyncProjectors($event, $dispatch, $appendOrder, $recordedAt);

                $this->projectorContext->dispatching($dispatch, function () use ($event, $dispatch): void {
                    foreach ($this->projectors->all() as $projector) {
                        if (! $projector->shouldProject($event, $dispatch)) {
                            continue;
                        }

                        $projector->on($event);
                    }
                });

                // Correction → invalidate snapshots taken at or after the corrected
                // event's aggregate_version. Cross-aggregate event_id references
                // resolve to no row and result in a silent no-op.
                if (
                    $context->releaseId === null
                    && $event instanceof CorrectionEvent
                    && $event->metadata->correctsEventId !== null
                ) {
                    $targetVersion = $this->connection()->table(self::TABLE)
                        ->where('event_id', $event->metadata->correctsEventId)
                        ->where('aggregate_type', $aggregateType)
                        ->where('aggregate_id', $aggregateId)
                        ->value('aggregate_version');

                    if ($targetVersion !== null) {
                        $invalidatedSnapshots = $this->snapshots->invalidateFrom($aggregateType, $aggregateId, (int) $targetVersion) > 0;
                    }
                }

                // Lazy snapshot creation: replay the post-append stream into a
                // fresh aggregate and persist a snapshot at each exact positive
                // threshold multiple.
                $wroteThresholdSnapshot = false;

                if (
                    $bumpsLiveAggregateVersion
                    && $this->snapshotThreshold > 0
                    && $nextVersion > 0
                    && $nextVersion % $this->snapshotThreshold === 0
                ) {
                    $this->maybeWriteSnapshot($aggregateType, $aggregateId);
                    $wroteThresholdSnapshot = true;
                }

                if (
                    $context->releaseId === null
                    && $aggregateClass !== null
                    && is_subclass_of($aggregateClass, SnapshotCapable::class)
                    && $this->shouldQueueSnapshotCandidate(
                        $aggregateType,
                        $aggregateId,
                        $invalidatedSnapshots ?? false,
                        $wroteThresholdSnapshot,
                    )
                ) {
                    $this->snapshotCandidates->markDirty($aggregateType, $aggregateId, $appendOrder);
                }

                if ($queuedOutboxDrain && (bool) config('photon.versioned_state.async.dispatch_drain_job', true)) {
                    $this->connection()->afterCommit(function (): void {
                        DrainEventOutbox::dispatch(
                            limit: max(1, (int) config('photon.versioned_state.async.drain_job_limit', 100)),
                        )->onQueue((string) config('photon.versioned_state.async.queue', 'default'));
                    });
                }

                $this->rememberReleaseProjectionMutation($aggregateType, $aggregateId, $event);
            });
        } catch (\Throwable $e) {
            $outcome = 'error';
            throw $e;
        } finally {
            $this->resetStagedReleaseProjectionCacheIfOutsideTransaction();
            $elapsed = (hrtime(true) - $start) / 1_000_000_000;
            $this->metrics->histogram(MetricNames::WRITE_LATENCY, $elapsed, [
                'aggregate_type' => $aggregateType,
                'outcome' => $outcome,
            ]);
            $this->metrics->counter(MetricNames::EVENTS_APPENDED, 1, [
                'aggregate_type' => $aggregateType,
                'outcome' => $outcome,
            ]);
        }
    }

    /**
     * @param  class-string<Aggregate>|null  $aggregateClass
     */
    private function assertAggregateIdContract(?string $aggregateClass, string $aggregateId): void
    {
        if ($aggregateClass === null || ! is_a($aggregateClass, ValidatesAggregateId::class, true)) {
            return;
        }

        $aggregateClass::assertAggregateId($aggregateId);
    }

    /**
     * @return iterable<Event>
     */
    public function loadStream(string $aggregateType, string $aggregateId): iterable
    {
        return $this->traceRead('stream', ['aggregate_type' => $aggregateType], function () use ($aggregateType, $aggregateId) {
            if ($this->rows !== null) {
                return $this->hydrateStoredRows($this->rows->streamAggregate($aggregateType, $aggregateId));
            }

            $rows = $this->connection()->table(self::TABLE)
                ->where('aggregate_type', $aggregateType)
                ->where('aggregate_id', $aggregateId)
                ->whereNull('release_id')
                ->orderBy('append_order')
                ->cursor();

            return $this->hydrateRows($rows);
        });
    }

    /**
     * Stream events with aggregate_version <= $upToVersion. Correction /
     * internal / CRDT-body events that share their predecessor's version
     * are included when $upToVersion equals that shared version.
     *
     * Used by ReferenceResolver (pinned_revision) and the upcoming
     * time-travel AsOf query slice.
     *
     * @return iterable<Event>
     */
    public function loadStreamUpToVersion(string $aggregateType, string $aggregateId, int $upToVersion): iterable
    {
        return $this->traceRead('stream_up_to_version', ['aggregate_type' => $aggregateType], function () use ($aggregateType, $aggregateId, $upToVersion) {
            if ($this->rows !== null) {
                return $this->hydrateStoredRows($this->rows->streamAggregateUpToVersion($aggregateType, $aggregateId, $upToVersion));
            }

            $rows = $this->connection()->table(self::TABLE)
                ->where('aggregate_type', $aggregateType)
                ->where('aggregate_id', $aggregateId)
                ->whereNull('release_id')
                ->where('aggregate_version', '<=', $upToVersion)
                ->orderBy('append_order')
                ->cursor();

            return $this->hydrateRows($rows);
        });
    }

    /**
     * Stream events effective_at <= $upToTime. Pure point-in-time view; used
     * by ReferenceResolver (pinned_time) and the time-travel slice.
     *
     * @return iterable<Event>
     */
    public function loadStreamUpToTime(string $aggregateType, string $aggregateId, DateTimeImmutable $upToTime): iterable
    {
        return $this->traceRead('stream_up_to_time', ['aggregate_type' => $aggregateType], function () use ($aggregateType, $aggregateId, $upToTime) {
            if ($this->rows !== null) {
                return $this->hydrateStoredRows($this->rows->streamAggregateUpToTime($aggregateType, $aggregateId, $upToTime));
            }

            $boundary = $upToTime->setTimezone(new DateTimeZone('UTC'));

            $rows = $this->connection()->table(self::TABLE)
                ->where('aggregate_type', $aggregateType)
                ->where('aggregate_id', $aggregateId)
                ->whereNull('release_id')
                ->where('effective_at', '<=', $boundary)
                ->orderBy('append_order')
                ->cursor();

            return $this->hydrateRows($rows);
        });
    }

    /**
     * @template T
     *
     * @param  array<string, scalar|null>  $extraAttributes
     * @param  \Closure(): T  $work
     * @return T
     */
    private function traceRead(string $mode, array $extraAttributes, \Closure $work): mixed
    {
        $start = hrtime(true);
        $outcome = 'ok';
        try {
            return $this->tracer->span(
                SpanNames::EVENT_STORE_READ,
                ['mode' => $mode] + $extraAttributes,
                $work,
            );
        } catch (\Throwable $e) {
            $outcome = 'error';
            throw $e;
        } finally {
            $elapsed = (hrtime(true) - $start) / 1_000_000_000;
            $tags = ['mode' => $mode, 'outcome' => $outcome];
            if (isset($extraAttributes['aggregate_type'])) {
                $tags['aggregate_type'] = (string) $extraAttributes['aggregate_type'];
            }
            $this->metrics->histogram(MetricNames::READ_LATENCY, $elapsed, $tags);
        }
    }

    /**
     * Load the latest valid snapshot (if any) plus the suffix of events after
     * that snapshot boundary. This includes later version-bumping events and
     * same-version non-bumping rows recorded after the snapshot was created.
     * When no valid snapshot exists, returns the full stream from version 0.
     *
     * Callers that recognize SnapshotCapable hydrate the aggregate via
     * fromSnapshotPayload and then apply() the suffix events.
     *
     * Note for Phase 11 (blue-green projection rebuild): this method does NOT
     * dispatch projectors and does NOT open a replay scope. When the rebuild
     * loop wraps projector dispatch over historical events, it must call
     * ReplayContext::startReplay()/stopReplay() inside try/finally so
     * Projector::isReplaying() and AssertNoSideEffectsDuringReplay observe a
     * consistent flag throughout the rebuild.
     */
    public function loadStreamFromSnapshot(string $aggregateType, string $aggregateId): HydratedStream
    {
        return $this->traceRead('snapshot', ['aggregate_type' => $aggregateType], function () use ($aggregateType, $aggregateId) {
            $storedStream = $this->snapshotHistoryLoader->loadCurrentSuffix($aggregateType, $aggregateId);

            return new HydratedStream(
                $storedStream['snapshot'],
                $this->hydrateStoredRows($storedStream['history']),
            );
        });
    }

    /**
     * @return array{snapshot:?Snapshot,history:list<StoredEventEnvelope>,maxAggregateVersion:?int}|null
     */
    public function loadStoredStreamFromSnapshotAt(
        string $aggregateType,
        string $aggregateId,
        DateTimeImmutable $upToTime,
    ): ?array {
        return $this->loadStoredStreamsFromSnapshotAt($aggregateType, [$aggregateId], $upToTime)[$aggregateId] ?? null;
    }

    /**
     * @param  list<string>  $aggregateIds
     * @return array<string, array{snapshot:?Snapshot,history:list<StoredEventEnvelope>,maxAggregateVersion:int}>
     */
    public function loadStoredStreamsFromSnapshotAt(
        string $aggregateType,
        array $aggregateIds,
        DateTimeImmutable $upToTime,
    ): array {
        return $this->traceRead('snapshot_as_of', ['aggregate_type' => $aggregateType], function () use ($aggregateType, $aggregateIds, $upToTime) {
            if ($this->rows === null) {
                throw new \LogicException('OrderedEventRowSource is required for snapshot-backed as-of replay.');
            }

            $maxAggregateVersions = $this->rows->maxAggregateVersionsUpToTime(
                $aggregateType,
                $aggregateIds,
                $upToTime,
            );

            if ($maxAggregateVersions === []) {
                return [];
            }

            $snapshots = $this->snapshots->loadLatestValidAtOrBeforeVersionsCoveredByTime(
                $aggregateType,
                $maxAggregateVersions,
                $upToTime,
            );
            $afterAggregateVersions = [];

            foreach ($snapshots as $aggregateId => $snapshot) {
                $afterAggregateVersions[$aggregateId] = $snapshot->atAggregateVersion;
            }

            $histories = $this->rows->streamAggregatesUpToTime(
                $aggregateType,
                array_keys($maxAggregateVersions),
                $upToTime,
                $afterAggregateVersions,
            );
            $storedStreams = [];

            foreach ($maxAggregateVersions as $aggregateId => $maxAggregateVersion) {
                $snapshot = $snapshots[$aggregateId] ?? null;
                $storedStreams[$aggregateId] = [
                    'snapshot' => $snapshot,
                    'history' => $histories[$aggregateId] ?? [],
                    'maxAggregateVersion' => $maxAggregateVersion,
                ];
            }

            return $storedStreams;
        });
    }

    /**
     * @return iterable<Event>
     */
    public function loadByRelease(string $releaseId): iterable
    {
        return $this->traceRead('release', [], function () use ($releaseId) {
            if ($this->rows !== null) {
                return $this->hydrateStoredRows($this->rows->streamRelease($releaseId));
            }

            return $this->loadByContext('release_id', $releaseId);
        });
    }

    /**
     * @return iterable<Event>
     */
    public function loadReleaseStream(string $releaseId, string $aggregateType, string $aggregateId): iterable
    {
        return $this->traceRead('release_stream', ['aggregate_type' => $aggregateType], function () use ($releaseId, $aggregateType, $aggregateId) {
            if ($this->rows !== null) {
                return $this->hydrateStoredRows($this->rows->streamReleaseAggregate($releaseId, $aggregateType, $aggregateId));
            }

            $rows = $this->connection()->table(self::TABLE)
                ->where('release_id', $releaseId)
                ->where('aggregate_type', $aggregateType)
                ->where('aggregate_id', $aggregateId)
                ->orderBy('append_order')
                ->cursor();

            return $this->hydrateRows($rows);
        });
    }

    /**
     * @return iterable<Event>
     */
    public function loadByOperation(string $operationId): iterable
    {
        return $this->traceRead('operation', [], function () use ($operationId) {
            if ($this->rows !== null) {
                return $this->hydrateStoredRows($this->rows->streamOperation($operationId));
            }

            return $this->loadByContext('operation_id', $operationId);
        });
    }

    /**
     * @return iterable<Event>
     */
    public function loadByCorrelation(string $correlationId): iterable
    {
        return $this->traceRead('correlation', [], function () use ($correlationId) {
            if ($this->rows !== null) {
                return $this->hydrateStoredRows($this->rows->streamCorrelation($correlationId));
            }

            return $this->loadByContext('correlation_id', $correlationId);
        });
    }

    private function loadByContext(string $column, string $value): iterable
    {
        $rows = $this->connection()->table(self::TABLE)
            ->where($column, $value)
            ->orderBy('append_order')
            ->cursor();

        return $this->hydrateRows($rows);
    }

    private function hydrateRows(iterable $rows): Generator
    {
        foreach ($rows as $row) {
            yield $this->hydrateRow($row);
        }
    }

    /**
     * @param  iterable<StoredEventEnvelope>  $rows
     */
    private function hydrateStoredRows(iterable $rows): Generator
    {
        foreach ($rows as $row) {
            yield $this->storedEventHydrator->hydrate($row);
        }
    }

    private function reserveAppendOrder(): int
    {
        if ($this->connection()->getDriverName() === 'pgsql') {
            $row = $this->connection()->selectOne("SELECT nextval('photon_events_append_order_seq') AS append_order");

            return (int) ($row->append_order ?? throw new \LogicException('Postgres append-order sequence did not return a value.'));
        }

        return ((int) $this->connection()->table('photon_event_write_guards')->max('append_order')) + 1;
    }

    private function hydrateRow(object $row): Event
    {
        return $this->storedEventHydrator->hydrate(
            StoredEventEnvelope::fromDatabaseRow((object) [
                'event_id' => $row->event_id,
                'append_order' => $row->append_order ?? 0,
                'aggregate_type' => $row->aggregate_type,
                'aggregate_id' => $row->aggregate_id,
                'aggregate_version' => $row->aggregate_version,
                'event_type' => $row->event_type,
                'schema_version' => $row->schema_version,
                'payload' => $this->decodeJson($row->payload),
                'metadata' => $this->decodeJson($row->metadata),
                'parent_event_id' => $row->parent_event_id ?? null,
                'release_id' => $row->release_id ?? null,
                'operation_id' => $row->operation_id ?? null,
                'correlation_id' => $row->correlation_id ?? null,
                'effective_at' => $row->effective_at,
                'recorded_at' => $row->recorded_at,
                'bumps_aggregate_version' => $row->bumps_aggregate_version ?? false,
            ]),
        );
    }

    private function enqueueAsyncProjectors(
        Event $event,
        ProjectorDispatchContext $dispatch,
        int $appendOrder,
        DateTimeImmutable $recordedAt,
    ): bool {
        $queued = false;

        foreach ($this->asyncProjectors->all() as $projector) {
            if (! $projector->shouldProject($event, $dispatch)) {
                continue;
            }

            $this->connection()->table('event_outbox')->insertOrIgnore([
                'projector' => $projector::class,
                'event_id' => $event->eventId,
                'append_order' => $appendOrder,
                'aggregate_type' => $dispatch->aggregateType,
                'aggregate_id' => $dispatch->aggregateId,
                'aggregate_version' => $dispatch->aggregateVersion,
                'event_type' => $event::class,
                'recorded_at' => $this->formatTimestamp($recordedAt),
                'available_at' => $this->formatTimestamp($recordedAt),
                'attempt_count' => 0,
                'created_at' => $this->formatTimestamp($recordedAt),
                'updated_at' => $this->formatTimestamp($recordedAt),
            ]);
            $queued = true;
        }

        return $queued;
    }

    /**
     * Take the per-aggregate transactional locks (advisory + FOR UPDATE on the
     * latest row) and return the persisted aggregate_version in a single
     * round-trip. Returns 0 for an empty stream — matches the
     * "expectedAggregateVersion=0 ⇒ empty stream" convention.
     *
     * Both locks are released at COMMIT/ROLLBACK of the surrounding tx, so a
     * caller relying on the returned version to compute nextVersion does not
     * race with another writer for the same aggregate.
     */
    public function lockAndReadVersion(string $aggregateType, string $aggregateId): int
    {
        if ($this->connection()->transactionLevel() === 0) {
            throw new \LogicException('EventStore::lockAndReadVersion must be invoked inside a DB transaction; pg_advisory_xact_lock and FOR UPDATE are tx-scoped and would be released immediately at autocommit.');
        }

        if ($this->connection()->getDriverName() === 'pgsql') {
            $key = $aggregateType.':'.$aggregateId;
            $this->connection()->select('SELECT pg_advisory_xact_lock(hashtext(?)) AS locked', [$key]);
        }

        $latest = $this->connection()->table('photon_event_write_guards')
            ->where('bumps_aggregate_version', true)
            ->where('guard_aggregate_type', $aggregateType)
            ->where('guard_aggregate_id', $aggregateId)
            ->orderByDesc('guard_aggregate_version')
            ->orderByDesc('append_order')
            ->limit(1)
            ->lockForUpdate()
            ->first([
                'event_id',
                'append_order',
                'bumps_aggregate_version',
                'guard_aggregate_type',
                'guard_aggregate_id',
                'guard_aggregate_version',
            ]);

        if ($latest === null) {
            return 0;
        }

        return $this->assertValidWriteGuardRow($latest)['guard_aggregate_version']
            ?? throw new \LogicException(sprintf(
                'Event write guard row for aggregate [%s:%s] is missing its guarded version.',
                $aggregateType,
                $aggregateId,
            ));
    }

    /**
     * Stamp any null field of the triad (correlation_id, command_id,
     * causation_id) on the event's metadata from the active CausationContext
     * scope. Caller-provided non-null values are NEVER overwritten so a
     * handler that wants to forge a custom triad (legacy import, replay
     * helper) can do so explicitly via Event::withMetadata().
     */
    private function enrichWithCausation(Event $event): Event
    {
        $metadata = $event->metadata;

        $correlationId = $metadata->correlationId ?? $this->causation->currentCorrelationId();
        $commandId = $metadata->commandId ?? $this->causation->currentCommandId();
        $causationId = $metadata->causationId ?? $this->causation->currentCausationId();
        $actor = $metadata->actor ?? $this->causation->currentActor();

        if (
            $correlationId === $metadata->correlationId
            && $commandId === $metadata->commandId
            && $causationId === $metadata->causationId
            && $actor === $metadata->actor
        ) {
            return $event;
        }

        return $event->withMetadata(EventMetadata::fromArray(array_merge(
            $metadata->toArray(),
            [
                'correlation_id' => $correlationId,
                'command_id' => $commandId,
                'causation_id' => $causationId,
                'actor' => $actor,
            ],
        )));
    }

    private function normalizeCorrectionMetadata(Event $event): Event
    {
        $metadata = $event->metadata;
        $normalized = [
            'is_correction' => $event instanceof CorrectionEvent,
            'corrects_event_id' => $event instanceof CorrectionEvent
                ? $metadata->correctsEventId
                : null,
        ];

        if (
            $metadata->isCorrection === $normalized['is_correction']
            && $metadata->correctsEventId === $normalized['corrects_event_id']
        ) {
            return $event;
        }

        return $event->withMetadata(EventMetadata::fromArray(array_merge(
            $metadata->toArray(),
            $normalized,
        )));
    }

    private function enrichWithOperationInverses(
        Event $event,
        string $aggregateType,
        string $aggregateId,
        int $previousVersion,
        AppendContext $context,
    ): Event {
        if ($context->operationId === null) {
            return $event;
        }

        if (! $this->operationInverses->supports($aggregateType, $event)) {
            return $event;
        }

        $before = $this->reconstituteAggregate($aggregateType, $aggregateId);
        $descriptors = $this->operationInverses->describe(
            $aggregateType,
            $aggregateId,
            $event,
            $before,
            $previousVersion + 1,
        );

        if ($descriptors === []) {
            return $event;
        }

        $metadata = $event->metadata;

        return $event->withMetadata(EventMetadata::fromArray(array_merge(
            $metadata->toArray(),
            [
                'inverse_events' => array_map(
                    static fn (InverseEventDescriptor $descriptor): array => $descriptor->toArray(),
                    $descriptors,
                ),
            ],
        )));
    }

    /**
     * @param  class-string<Aggregate>|null  $aggregateClass
     */
    private function assertExpectedAggregateVersionContract(
        string $aggregateType,
        string $aggregateId,
        ?string $aggregateClass,
        ?int $expectedAggregateVersion,
    ): void {
        if (
            $expectedAggregateVersion === null
            || $aggregateClass === null
            || ! is_a($aggregateClass, NoConcurrencyControl::class, true)
        ) {
            return;
        }

        throw new \LogicException(sprintf(
            'Aggregate [%s] (%s) does not support optimistic concurrency; expectedAggregateVersion must be null for aggregate [%s].',
            $aggregateType,
            $aggregateClass,
            $aggregateId,
        ));
    }

    /**
     * @return array<string, int|string|bool|null>
     */
    private function guardRowPayload(
        string $eventId,
        int $appendOrder,
        string $aggregateType,
        string $aggregateId,
        int $aggregateVersion,
        bool $bumpsAggregateVersion,
        DateTimeImmutable $timestamp,
    ): array {
        return $this->assertValidWriteGuardRow([
            'event_id' => $eventId,
            'append_order' => $appendOrder,
            'bumps_aggregate_version' => $bumpsAggregateVersion,
            'guard_aggregate_type' => $bumpsAggregateVersion ? $aggregateType : null,
            'guard_aggregate_id' => $bumpsAggregateVersion ? $aggregateId : null,
            'guard_aggregate_version' => $bumpsAggregateVersion ? $aggregateVersion : null,
            'created_at' => $this->formatTimestamp($timestamp),
            'updated_at' => $this->formatTimestamp($timestamp),
        ]);
    }

    /**
     * @param  object|array<string, mixed>  $row
     * @return array<string, int|string|bool|null>
     */
    private function assertValidWriteGuardRow(object|array $row): array
    {
        $eventId = $this->nullableString($this->guardRowValue($row, 'event_id')) ?? 'unknown';
        $guardAggregateType = $this->nullableString($this->guardRowValue($row, 'guard_aggregate_type'));
        $guardAggregateId = $this->nullableString($this->guardRowValue($row, 'guard_aggregate_id'));
        $guardAggregateVersionValue = $this->guardRowValue($row, 'guard_aggregate_version');
        $guardAggregateVersion = is_numeric($guardAggregateVersionValue)
            ? (int) $guardAggregateVersionValue
            : null;
        $bumpsAggregateVersion = (bool) ($this->guardRowValue($row, 'bumps_aggregate_version') ?? false);
        $hasAnyGuardValue = $guardAggregateType !== null
            || $guardAggregateId !== null
            || $guardAggregateVersion !== null;
        $hasCompleteGuardTriplet = $guardAggregateType !== null
            && $guardAggregateId !== null
            && $guardAggregateVersion !== null;

        if ($bumpsAggregateVersion && ! $hasCompleteGuardTriplet) {
            throw new \LogicException(sprintf(
                'Event write guard row for event [%s] is malformed: version-bumping rows require a fully populated guard triplet.',
                $eventId,
            ));
        }

        if (! $bumpsAggregateVersion && $hasAnyGuardValue) {
            throw new \LogicException(sprintf(
                'Event write guard row for event [%s] is malformed: non-bumping rows must keep the guard triplet null.',
                $eventId,
            ));
        }

        return is_array($row)
            ? $row
            : [
                'event_id' => $eventId,
                'append_order' => $this->guardRowValue($row, 'append_order'),
                'bumps_aggregate_version' => $bumpsAggregateVersion,
                'guard_aggregate_type' => $guardAggregateType,
                'guard_aggregate_id' => $guardAggregateId,
                'guard_aggregate_version' => $guardAggregateVersion,
            ];
    }

    private function guardRowValue(object|array $row, string $key): mixed
    {
        if (is_array($row)) {
            return $row[$key] ?? null;
        }

        return $row->{$key} ?? null;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    private function reconstituteAggregate(string $aggregateType, string $aggregateId): ?Aggregate
    {
        $aggregateClass = $this->aggregates->classFor($aggregateType);

        if ($aggregateClass === null) {
            return null;
        }

        $stream = $this->loadStreamFromSnapshot($aggregateType, $aggregateId);

        if (method_exists($aggregateClass, 'rehydrate')) {
            /** @var Aggregate $aggregate */
            $aggregate = $aggregateClass::rehydrate($stream);

            return $aggregate;
        }

        /** @var Aggregate $aggregate */
        $aggregate = $aggregateClass::reconstitute($stream->events);

        return $aggregate;
    }

    private function maybeWriteSnapshot(string $aggregateType, string $aggregateId): void
    {
        $this->snapshotMaterializer->materialize($aggregateType, $aggregateId);
    }

    private function shouldQueueSnapshotCandidate(
        string $aggregateType,
        string $aggregateId,
        bool $invalidatedSnapshots,
        bool $wroteThresholdSnapshot,
    ): bool {
        if (! $this->queuedSnapshotSchedulingEnabledFor($aggregateType)) {
            return false;
        }

        if ($wroteThresholdSnapshot) {
            return false;
        }

        if ($invalidatedSnapshots) {
            return true;
        }

        return $this->snapshots->loadLatestValid($aggregateType, $aggregateId) !== null;
    }

    private function queuedSnapshotSchedulingEnabledFor(string $aggregateType): bool
    {
        $definitions = config('photon.versioned_state.snapshots.schedule.take', []);

        if (! is_array($definitions)) {
            return false;
        }

        foreach ($definitions as $definition) {
            if (! is_array($definition)) {
                continue;
            }

            $configuredType = trim((string) ($definition['aggregate_type'] ?? ''));
            $mode = trim((string) ($definition['mode'] ?? 'queued'));

            if ($configuredType === $aggregateType && $mode === 'queued') {
                return true;
            }
        }

        return false;
    }

    private function encodeJson(mixed $value): string
    {
        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }

        if ($raw === null || $raw === '') {
            return [];
        }

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) $raw, true, flags: JSON_THROW_ON_ERROR);

        return $decoded;
    }

    private function formatTimestamp(DateTimeImmutable $at): string
    {
        return $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private function lockReleaseProjectionRow(string $aggregateType, string $aggregateId, Event $event): void
    {
        if ($aggregateType !== Release::TYPE || $event instanceof ReleaseCreated) {
            return;
        }

        $this->lockedReleaseProjectionState($aggregateId);
    }

    private function assertReleaseAcceptsStagedEvents(AppendContext $context): void
    {
        if (! is_string($context->releaseId) || $context->releaseId === '') {
            return;
        }

        $release = $this->lockedReleaseProjectionState($context->releaseId);

        if ($release === null) {
            throw new \LogicException(sprintf(
                'Cannot append staged events to missing release [%s].',
                $context->releaseId,
            ));
        }

        if ($release['status'] === 'cancelled') {
            throw new \LogicException(sprintf(
                'Cannot append staged events to cancelled release [%s].',
                $context->releaseId,
            ));
        }

        if ($release['status'] === 'published') {
            throw new \LogicException(sprintf(
                'Cannot append staged events to published release [%s].',
                $context->releaseId,
            ));
        }
    }

    /**
     * @return array{status:string}|null
     */
    private function lockedReleaseProjectionState(string $releaseId): ?array
    {
        if (array_key_exists($releaseId, $this->stagedReleaseProjectionCache)) {
            return $this->stagedReleaseProjectionCache[$releaseId];
        }

        $release = $this->connection()->table('releases')
            ->where('id', $releaseId)
            ->lockForUpdate()
            ->first(['id', 'status']);

        if ($release === null) {
            return null;
        }

        return $this->stagedReleaseProjectionCache[$releaseId] = [
            'status' => (string) $release->status,
        ];
    }

    private function rememberReleaseProjectionMutation(string $aggregateType, string $aggregateId, Event $event): void
    {
        if ($aggregateType !== Release::TYPE) {
            return;
        }

        if ($event instanceof ReleaseCreated) {
            $this->stagedReleaseProjectionCache[$aggregateId] = [
                'status' => Release::STATUS_DRAFT,
            ];

            return;
        }

        if ($event instanceof ReleasePublished) {
            $this->stagedReleaseProjectionCache[$aggregateId] = [
                'status' => Release::STATUS_PUBLISHED,
            ];

            return;
        }

        if ($event instanceof ReleaseCancelled) {
            $this->stagedReleaseProjectionCache[$aggregateId] = [
                'status' => Release::STATUS_CANCELLED,
            ];
        }
    }

    private function resetStagedReleaseProjectionCacheIfOutsideTransaction(): void
    {
        if ($this->connection()->transactionLevel() === 0) {
            $this->clearStagedReleaseProjectionCache();
        }
    }

    private function bindStagedReleaseProjectionCacheToCurrentTransaction(): void
    {
        if ($this->connection()->transactionLevel() === 0 || $this->stagedReleaseProjectionCacheBoundToTransaction) {
            return;
        }

        $this->clearStagedReleaseProjectionCache();
        $this->stagedReleaseProjectionCacheBoundToTransaction = true;

        $this->connection()->afterCommit(function (): void {
            $this->clearStagedReleaseProjectionCache();
        });
        $this->connection()->afterRollBack(function (): void {
            $this->clearStagedReleaseProjectionCache();
        });
    }

    private function clearStagedReleaseProjectionCache(): void
    {
        $this->stagedReleaseProjectionCache = [];
        $this->stagedReleaseProjectionCacheBoundToTransaction = false;
    }

    public static function newAggregateId(): string
    {
        return (string) Str::uuid7();
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
