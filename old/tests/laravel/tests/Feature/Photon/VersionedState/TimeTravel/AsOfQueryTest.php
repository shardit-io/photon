<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Archive\ArchiveStorage;
use Init\Photon\VersionedState\Archive\FilesystemArchiveStorage;
use Init\Photon\VersionedState\Async\ColdStorageMover;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\Async\PartitionMonth;
use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\History\OrderedEventRowSource;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Photon\VersionedState\TimeTravel\AggregateReconstitutor;
use Init\Photon\VersionedState\TimeTravel\AsOfQuery;
use Init\Photon\VersionedState\TimeTravel\BulkAsOfChunk;
use Init\Photon\VersionedState\TimeTravel\BulkAsOfItem;
use Init\Photon\VersionedState\TimeTravel\BulkAsOfPage;
use Init\Photon\VersionedState\TimeTravel\BulkAsOfQuery;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationAggregate;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationCreated;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationRetitled;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationTitleCorrected;

final class TimeTravelInstrumentedArchiveStorage implements ArchiveStorage
{
    public int $reads = 0;

    public int $manifestReads = 0;

    public function __construct(private readonly ArchiveStorage $inner) {}

    public function writePartitionArchive(string $partitionKey, array $archive): string
    {
        return $this->inner->writePartitionArchive($partitionKey, $archive);
    }

    public function readPartitionArchive(string $path): array
    {
        $this->reads++;

        return $this->inner->readPartitionArchive($path);
    }

    public function readPartitionArchiveManifest(string $path): array
    {
        $this->manifestReads++;

        return $this->inner->readPartitionArchiveManifest($path);
    }

    public function deletePartitionArchive(string $path): void
    {
        $this->inner->deletePartitionArchive($path);
    }

    public function exists(string $path): bool
    {
        return $this->inner->exists($path);
    }
}

beforeEach(function (): void {
    app()->instance(ProjectorRegistry::class, new ProjectorRegistry);
    app()->forgetInstance(ArchiveStorage::class);
    app()->forgetInstance(FilesystemArchiveStorage::class);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(AggregateReconstitutor::class);
    app()->forgetInstance(AsOfQuery::class);
    app()->forgetInstance(BulkAsOfQuery::class);

    PublicationAggregate::$appliedEvents = 0;

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(PublicationCreated::class);
    $types->register(PublicationRetitled::class);
    $types->register(PublicationTitleCorrected::class);

    /** @var AggregateRegistry $aggregates */
    $aggregates = app(AggregateRegistry::class);
    $aggregates->register('publication', PublicationAggregate::class);
});

function timeTravelSeedPublicationEvent(
    string $publicationId,
    Event $event,
    int $aggregateVersion,
    string $recordedAt,
    ?string $effectiveAt = null,
    ?string $releaseId = null,
): void {
    app(EventStore::class)->append(
        $event,
        'publication',
        $publicationId,
        expectedAggregateVersion: $event instanceof DoesNotIncrementAggregateVersion
            ? $aggregateVersion
            : $aggregateVersion - 1,
        context: new AppendContext(
            releaseId: $releaseId,
            effectiveAt: new DateTimeImmutable($effectiveAt ?? $recordedAt, new DateTimeZone('UTC')),
            recordedAt: new DateTimeImmutable($recordedAt, new DateTimeZone('UTC')),
        ),
    );
}

/**
 * @return list<string>
 */
function timeTravelCollectBulkIds(iterable $chunks): array
{
    $aggregateIds = [];

    foreach ($chunks as $chunk) {
        foreach ($chunk as $item) {
            $aggregateIds[] = $item->aggregateId;
        }
    }

    return $aggregateIds;
}

/**
 * @return array<string, PublicationAggregate>
 */
function timeTravelCollectBulkStates(iterable $chunks): array
{
    $states = [];

    foreach ($chunks as $chunk) {
        foreach ($chunk as $item) {
            $states[$item->aggregateId] = $item->state;
        }
    }

    return $states;
}

/**
 * @return array<string, mixed>
 */
function timeTravelReadEventMetadata(string $eventId): array
{
    $metadata = DB::table('photon_events')
        ->where('event_id', $eventId)
        ->value('metadata');

    if (is_array($metadata)) {
        return $metadata;
    }

    if (! is_string($metadata) || trim($metadata) === '') {
        return [];
    }

    /** @var array<string, mixed> $decoded */
    $decoded = json_decode($metadata, true, flags: JSON_THROW_ON_ERROR);

    return $decoded;
}

function timeTravelEnsureFixtureMonth(DateTimeImmutable $recordedAt): void
{
    if (DB::connection()->getDriverName() !== 'pgsql') {
        return;
    }

    $month = PartitionMonth::fromDateTime($recordedAt);
    $table = sprintf('photon_events_%s', str_replace('-', '_', $month->key));

    DB::statement(sprintf(
        "CREATE TABLE IF NOT EXISTS %s PARTITION OF photon_events FOR VALUES FROM ('%s') TO ('%s')",
        $table,
        $month->startsAt->format('Y-m-d H:i:s'),
        $month->endsAtExclusive->format('Y-m-d H:i:s'),
    ));
}

function timeTravelStripScopedArchiveSearchIndex(string $partitionKey): void
{
    $legacySearchIndex = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $partitionKey)
        ->value('search_index');

    $decodedLegacySearchIndex = is_string($legacySearchIndex)
        ? json_decode($legacySearchIndex, true, flags: JSON_THROW_ON_ERROR)
        : (array) $legacySearchIndex;

    unset(
        $decodedLegacySearchIndex['release_scopes'],
        $decodedLegacySearchIndex['null_release_aggregate_ids_by_type'],
        $decodedLegacySearchIndex['null_release_aggregate_min_effective_at_by_type'],
        $decodedLegacySearchIndex['null_release_partition_min_effective_at_by_type'],
    );

    DB::table(PartitionManager::TABLE)
        ->where('partition_key', $partitionKey)
        ->update([
            'search_index' => json_encode($decodedLegacySearchIndex, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ]);
}

function timeTravelStripScopedArchiveManifestSearchIndex(string $partitionKey): void
{
    $archivePath = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $partitionKey)
        ->value('archive_path');

    $path = trim((string) $archivePath);

    if ($path === '') {
        return;
    }

    $disk = (string) config('photon.versioned_state.partitions.archive_storage.disk', 'local');
    $contents = Storage::disk($disk)->get($path);
    /** @var array<string, mixed> $decoded */
    $decoded = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
    $manifest = is_array($decoded['manifest'] ?? null) ? $decoded['manifest'] : [];
    $searchIndex = is_array($manifest['search_index'] ?? null) ? $manifest['search_index'] : [];

    unset(
        $searchIndex['release_scopes'],
        $searchIndex['null_release_aggregate_ids_by_type'],
        $searchIndex['null_release_aggregate_min_effective_at_by_type'],
        $searchIndex['null_release_partition_min_effective_at_by_type'],
    );

    $decoded['manifest'] = array_merge($manifest, ['search_index' => $searchIndex]);

    Storage::disk($disk)->put(
        $path,
        json_encode($decoded, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
    );
}

it('replays later-recorded corrections for target events that are inside the as-of window', function (): void {
    /** @var OrderedEventRowSource $rows */
    $rows = app(OrderedEventRowSource::class);
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    /** @var AsOfQuery $query */
    $query = app(AsOfQuery::class);

    $publicationId = (string) Str::uuid7();

    timeTravelSeedPublicationEvent(
        $publicationId,
        new PublicationCreated($publicationId, 'draft'),
        1,
        '2026-05-11 10:00:00.000000',
    );

    $wrongRetitle = new PublicationRetitled('wrong');
    timeTravelSeedPublicationEvent(
        $publicationId,
        $wrongRetitle,
        2,
        '2026-05-11 10:01:00.000000',
    );

    $snapshots->save(
        'publication',
        $publicationId,
        atAggregateVersion: 1,
        payload: [
            'publication_id' => $publicationId,
            'title' => 'draft',
            'health_check' => '',
            'deleted' => false,
            'version' => 1,
        ],
        schemaVersion: 1,
    );

    timeTravelSeedPublicationEvent(
        $publicationId,
        new PublicationTitleCorrected(
            'corrected',
            metadata: new EventMetadata(
                isCorrection: true,
                correctsEventId: $wrongRetitle->eventId,
            ),
        ),
        2,
        '2026-05-11 10:05:00.000000',
    );

    timeTravelSeedPublicationEvent(
        $publicationId,
        new PublicationRetitled('scheduled'),
        3,
        '2026-05-11 10:06:00.000000',
        '2026-05-11 12:00:00.000000',
    );

    expect(DB::table('photon_events')
        ->where('aggregate_type', 'publication')
        ->where('aggregate_id', $publicationId)
        ->count())->toBe(4);
    expect(iterator_to_array($rows->streamAggregate('publication', $publicationId), false))->toHaveCount(4);
    $correctionEventId = DB::table('photon_events')
        ->where('aggregate_type', 'publication')
        ->where('aggregate_id', $publicationId)
        ->where('event_type', PublicationTitleCorrected::class)
        ->value('event_id');

    expect((bool) (timeTravelReadEventMetadata((string) $correctionEventId)['is_correction'] ?? false))->toBeTrue();

    /** @var PublicationAggregate $resolved */
    $resolved = $query->find(
        'publication',
        $publicationId,
        new DateTimeImmutable('2026-05-11 10:02:00.000000', new DateTimeZone('UTC')),
    );

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('corrected')
        ->and($resolved->version())->toBe(2);
});

it('returns null for a cutoff before aggregate creation', function (): void {
    /** @var AsOfQuery $query */
    $query = app(AsOfQuery::class);

    expect($query->find(
        'publication',
        (string) Str::uuid7(),
        new DateTimeImmutable('1990-01-01T00:00:00Z'),
    ))->toBeNull();
});

it('replays snapshot-backed as-of reads from the suffix only', function (): void {
    /** @var SnapshotStore $snapshots */
    $snapshots = app(SnapshotStore::class);
    /** @var AsOfQuery $query */
    $query = app(AsOfQuery::class);

    $publicationId = (string) Str::uuid7();
    $baseTime = new DateTimeImmutable('2026-05-11 10:00:00.000000', new DateTimeZone('UTC'));

    timeTravelSeedPublicationEvent($publicationId, new PublicationCreated($publicationId, 'v1'), 1, '2026-05-11 10:00:00.000000');

    for ($version = 2; $version <= 120; $version++) {
        $recordedAt = $baseTime->modify('+'.($version - 1).' minutes');
        timeTravelSeedPublicationEvent(
            $publicationId,
            new PublicationRetitled("v{$version}"),
            $version,
            $recordedAt->format('Y-m-d H:i:s.u'),
        );
    }

    $snapshots->save(
        'publication',
        $publicationId,
        atAggregateVersion: 110,
        payload: [
            'publication_id' => $publicationId,
            'title' => 'v110',
            'health_check' => '',
            'deleted' => false,
            'version' => 110,
        ],
        schemaVersion: 1,
    );

    $wrongRetitleId = DB::table('photon_events')
        ->where('aggregate_type', 'publication')
        ->where('aggregate_id', $publicationId)
        ->where('aggregate_version', 115)
        ->where('event_type', PublicationRetitled::class)
        ->value('event_id');

    expect($wrongRetitleId)->toBeString();

    timeTravelSeedPublicationEvent(
        $publicationId,
        new PublicationTitleCorrected(
            'v115-corrected',
            metadata: new EventMetadata(
                isCorrection: true,
                correctsEventId: (string) $wrongRetitleId,
            ),
        ),
        120,
        '2026-05-11 12:30:00.000000',
    );

    PublicationAggregate::$appliedEvents = 0;
    $eventQueries = [];

    DB::listen(static function ($query) use (&$eventQueries): void {
        if (str_contains($query->sql, 'photon_events')) {
            $eventQueries[] = [
                'sql' => $query->sql,
                'bindings' => count($query->bindings),
            ];
        }
    });

    /** @var PublicationAggregate $resolved */
    $resolved = $query->find(
        'publication',
        $publicationId,
        new DateTimeImmutable('2026-05-11 11:55:00.000000', new DateTimeZone('UTC')),
    );

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('v115-corrected')
        ->and($resolved->version())->toBe(116)
        ->and(PublicationAggregate::$appliedEvents)->toBe(7)
        ->and($eventQueries)->toHaveCount(3)
        ->and(max(array_map(
            static fn (array $entry): int => (int) $entry['bindings'],
            $eventQueries,
        )))->toBeLessThanOrEqual(6);
});

it('ignores non-correction events that try to spoof corrects_event_id metadata', function (): void {
    /** @var AsOfQuery $query */
    $query = app(AsOfQuery::class);

    $publicationId = (string) Str::uuid7();

    timeTravelSeedPublicationEvent(
        $publicationId,
        new PublicationCreated($publicationId, 'draft'),
        1,
        '2026-05-11 10:00:00.000000',
    );

    $wrongRetitle = new PublicationRetitled('wrong');
    timeTravelSeedPublicationEvent(
        $publicationId,
        $wrongRetitle,
        2,
        '2026-05-11 10:01:00.000000',
    );

    timeTravelSeedPublicationEvent(
        $publicationId,
        new PublicationRetitled(
            'spoofed',
            metadata: new EventMetadata(
                isCorrection: false,
                correctsEventId: $wrongRetitle->eventId,
            ),
        ),
        3,
        '2026-05-11 10:05:00.000000',
        '2026-05-11 12:00:00.000000',
    );

    $spoofEventId = DB::table('photon_events')
        ->where('aggregate_type', 'publication')
        ->where('aggregate_id', $publicationId)
        ->where('aggregate_version', 3)
        ->value('event_id');

    $spoofMetadata = timeTravelReadEventMetadata((string) $spoofEventId);

    expect((bool) ($spoofMetadata['is_correction'] ?? false))->toBeFalse()
        ->and($spoofMetadata['corrects_event_id'] ?? null)->toBeNull();

    /** @var PublicationAggregate $resolved */
    $resolved = $query->find(
        'publication',
        $publicationId,
        new DateTimeImmutable('2026-05-11 10:02:00.000000', new DateTimeZone('UTC')),
    );

    expect($resolved)->toBeInstanceOf(PublicationAggregate::class)
        ->and($resolved->title)->toBe('wrong')
        ->and($resolved->version())->toBe(2);
});

it('pages bulk as-of reads with opaque cursors and corrected states', function (): void {
    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);

    $publicationIds = [
        (string) Str::uuid7(),
        (string) Str::uuid7(),
        (string) Str::uuid7(),
    ];
    sort($publicationIds);

    timeTravelSeedPublicationEvent($publicationIds[0], new PublicationCreated($publicationIds[0], 'alpha'), 1, '2026-05-11 10:00:00.000000');
    $wrongRetitle = new PublicationRetitled('alpha-wrong');
    timeTravelSeedPublicationEvent($publicationIds[0], $wrongRetitle, 2, '2026-05-11 10:01:00.000000');
    timeTravelSeedPublicationEvent(
        $publicationIds[0],
        new PublicationTitleCorrected(
            'alpha-corrected',
            metadata: new EventMetadata(
                isCorrection: true,
                correctsEventId: $wrongRetitle->eventId,
            ),
        ),
        2,
        '2026-05-11 10:04:00.000000',
    );

    timeTravelSeedPublicationEvent($publicationIds[1], new PublicationCreated($publicationIds[1], 'beta'), 1, '2026-05-11 10:00:00.000000');
    timeTravelSeedPublicationEvent($publicationIds[1], new PublicationRetitled('beta-live'), 2, '2026-05-11 10:03:00.000000');

    timeTravelSeedPublicationEvent($publicationIds[2], new PublicationCreated($publicationIds[2], 'gamma'), 1, '2026-05-11 10:00:00.000000');
    timeTravelSeedPublicationEvent(
        $publicationIds[2],
        new PublicationRetitled('gamma-future'),
        2,
        '2026-05-11 10:05:00.000000',
        '2026-05-11 12:00:00.000000',
    );

    $cutoff = new DateTimeImmutable('2026-05-11 10:03:30.000000', new DateTimeZone('UTC'));

    $firstPage = $bulk->page('publication', $cutoff, 2);
    $secondPage = $bulk->page('publication', $cutoff, 2, $firstPage->nextCursor);
    $emptyPage = $bulk->page('publication', new DateTimeImmutable('1990-01-01T00:00:00Z'), 100);

    expect($firstPage)->toBeInstanceOf(BulkAsOfPage::class)
        ->and($firstPage->items)->toHaveCount(2)
        ->and($firstPage->items[0])->toBeInstanceOf(BulkAsOfItem::class)
        ->and($firstPage->nextCursor)->not->toBeNull();

    expect($secondPage->items)->toHaveCount(1)
        ->and($secondPage->nextCursor)->toBeNull();

    $pagedIds = array_map(
        static fn (BulkAsOfItem $item): string => $item->aggregateId,
        [...$firstPage->items, ...$secondPage->items],
    );

    expect($pagedIds)->toBe($publicationIds)
        ->and($firstPage->items[0]->state->title)->toBe('alpha-corrected')
        ->and($firstPage->items[1]->state->title)->toBe('beta-live')
        ->and($secondPage->items[0]->state->title)->toBe('gamma')
        ->and($emptyPage->items)->toBe([])
        ->and($emptyPage->nextCursor)->toBeNull();
});

it('streams bulk as-of reads in resumable bounded chunks without duplicate or skipped aggregates', function (): void {
    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);

    config()->set('photon.versioned_state.time_travel.max_chunk_size', 2);

    $publicationIds = [
        (string) Str::uuid7(),
        (string) Str::uuid7(),
        (string) Str::uuid7(),
    ];
    sort($publicationIds);

    foreach ($publicationIds as $index => $publicationId) {
        timeTravelSeedPublicationEvent(
            $publicationId,
            new PublicationCreated($publicationId, 'seed-'.$index),
            1,
            sprintf('2026-05-11 10:0%d:00.000000', $index),
        );
    }

    $chunks = iterator_to_array(
        $bulk->findMany(
            'publication',
            new DateTimeImmutable('2026-05-11 10:10:00.000000', new DateTimeZone('UTC')),
            chunkSize: 999,
        ),
        false,
    );

    expect($chunks)->toHaveCount(2)
        ->and($chunks[0])->toBeInstanceOf(BulkAsOfChunk::class)
        ->and($chunks[0]->items)->toHaveCount(2)
        ->and($chunks[1]->items)->toHaveCount(1)
        ->and(timeTravelCollectBulkIds($chunks))->toBe($publicationIds)
        ->and(array_keys(timeTravelCollectBulkStates($chunks)))->toBe($publicationIds);

    $resumedChunks = iterator_to_array(
        $bulk->findMany(
            'publication',
            new DateTimeImmutable('2026-05-11 10:10:00.000000', new DateTimeZone('UTC')),
            chunkSize: 999,
            cursor: $chunks[0]->nextCursor,
        ),
        false,
    );

    expect($chunks[0]->nextCursor)->not->toBeNull()
        ->and($resumedChunks)->toHaveCount(1)
        ->and($resumedChunks[0]->items)->toHaveCount(1)
        ->and(timeTravelCollectBulkIds($resumedChunks))->toBe([$publicationIds[2]]);
});

it('reflects newly appended in-window aggregates across repeated bulk pages in the same process', function (): void {
    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);

    $cutoff = new DateTimeImmutable('2026-05-11 10:10:00.000000', new DateTimeZone('UTC'));
    $initialPage = $bulk->page('publication', $cutoff, 10);

    expect($initialPage->items)->toBe([])
        ->and($initialPage->nextCursor)->toBeNull();

    $publicationId = (string) Str::uuid7();

    timeTravelSeedPublicationEvent(
        $publicationId,
        new PublicationCreated($publicationId, 'late-visible'),
        1,
        '2026-05-11 10:05:00.000000',
    );

    $refreshedPage = $bulk->page('publication', $cutoff, 10);
    $refreshedChunks = iterator_to_array($bulk->findMany('publication', $cutoff, chunkSize: 10), false);

    expect($refreshedPage->items)->toHaveCount(1)
        ->and($refreshedPage->items[0]->aggregateId)->toBe($publicationId)
        ->and($refreshedPage->items[0]->state->title)->toBe('late-visible')
        ->and($refreshedPage->nextCursor)->toBeNull()
        ->and(timeTravelCollectBulkIds($refreshedChunks))->toBe([$publicationId]);
});

it('clamps oversized page sizes for the HTTP surface', function (): void {
    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);

    config()->set('photon.versioned_state.time_travel.max_page_size', 2);

    $publicationIds = [
        (string) Str::uuid7(),
        (string) Str::uuid7(),
        (string) Str::uuid7(),
    ];
    sort($publicationIds);

    foreach ($publicationIds as $index => $publicationId) {
        timeTravelSeedPublicationEvent(
            $publicationId,
            new PublicationCreated($publicationId, 'page-'.$index),
            1,
            sprintf('2026-05-11 10:0%d:00.000000', $index),
        );
    }

    $page = $bulk->page(
        'publication',
        new DateTimeImmutable('2026-05-11 10:10:00.000000', new DateTimeZone('UTC')),
        999,
    );

    expect($page->items)->toHaveCount(2)
        ->and($page->nextCursor)->not->toBeNull();
});

it('keeps bulk page read cost flat as page size grows', function (): void {
    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);

    config()->set('photon.versioned_state.time_travel.max_page_size', 3);

    $publicationIds = [
        (string) Str::uuid7(),
        (string) Str::uuid7(),
        (string) Str::uuid7(),
        (string) Str::uuid7(),
    ];
    sort($publicationIds);

    foreach ($publicationIds as $index => $publicationId) {
        timeTravelSeedPublicationEvent(
            $publicationId,
            new PublicationCreated($publicationId, 'budget-'.$index),
            1,
            sprintf('2026-05-11 10:0%d:00.000000', $index),
        );
    }

    $eventQueries = [];

    DB::listen(static function ($query) use (&$eventQueries): void {
        if (str_contains($query->sql, 'photon_events')) {
            $eventQueries[] = $query->sql;
        }
    });

    $smallPage = $bulk->page(
        'publication',
        new DateTimeImmutable('2026-05-11 10:10:00.000000', new DateTimeZone('UTC')),
        1,
    );
    $smallPageQueries = count($eventQueries);
    $eventQueries = [];

    $largePage = $bulk->page(
        'publication',
        new DateTimeImmutable('2026-05-11 10:10:00.000000', new DateTimeZone('UTC')),
        999,
    );
    $largePageQueries = count($eventQueries);

    expect($smallPage->items)->toHaveCount(1)
        ->and($smallPage->nextCursor)->not->toBeNull()
        ->and($largePage->items)->toHaveCount(3)
        ->and($largePageQueries)->toBeLessThanOrEqual($smallPageQueries)
        ->and($largePageQueries)->toBeLessThanOrEqual(4);
});

it('rejects malformed and mismatched bulk cursors', function (): void {
    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);

    $publicationIds = [
        (string) Str::uuid7(),
        (string) Str::uuid7(),
    ];
    sort($publicationIds);

    foreach ($publicationIds as $index => $publicationId) {
        timeTravelSeedPublicationEvent(
            $publicationId,
            new PublicationCreated($publicationId, 'cursor-'.$index),
            1,
            sprintf('2026-05-11 10:0%d:00.000000', $index),
        );
    }

    $cutoff = new DateTimeImmutable('2026-05-11 10:10:00.000000', new DateTimeZone('UTC'));
    $page = $bulk->page('publication', $cutoff, 1);

    expect($page->nextCursor)->not->toBeNull();
    expect(fn () => $bulk->page('publication', $cutoff, 1, 'not-a-cursor'))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => $bulk->page('publication', new DateTimeImmutable('2026-05-11 11:10:00.000000', new DateTimeZone('UTC')), 1, $page->nextCursor))
        ->toThrow(InvalidArgumentException::class);
});

it('returns archived aggregates through bulk paging and chunking without rereading the same archive', function (): void {
    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new TimeTravelInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(AggregateReconstitutor::class);
    app()->forgetInstance(AsOfQuery::class);
    app()->forgetInstance(BulkAsOfQuery::class);

    $monthAnchor = new DateTimeImmutable('first day of this month 00:00:00 UTC');
    $archivedMonth = $monthAnchor->sub(new DateInterval('P2Y'))->setTime(8, 0);
    $liveMonth = $monthAnchor->setTime(9, 0);
    $archivedId = '00000000-0000-7000-8000-000000000001';
    $liveId = '00000000-0000-7000-8000-000000000002';

    timeTravelEnsureFixtureMonth($archivedMonth);
    timeTravelEnsureFixtureMonth($liveMonth);

    timeTravelSeedPublicationEvent($archivedId, new PublicationCreated($archivedId, 'archived-draft'), 1, $archivedMonth->format('Y-m-d 08:00:00.000000'));
    $wrongRetitle = new PublicationRetitled('archived-wrong');
    timeTravelSeedPublicationEvent($archivedId, $wrongRetitle, 2, $archivedMonth->format('Y-m-d 08:01:00.000000'));
    timeTravelSeedPublicationEvent(
        $archivedId,
        new PublicationTitleCorrected(
            'archived-corrected',
            metadata: new EventMetadata(
                isCorrection: true,
                correctsEventId: $wrongRetitle->eventId,
            ),
        ),
        2,
        $archivedMonth->format('Y-m-d 08:02:00.000000'),
    );
    timeTravelSeedPublicationEvent($liveId, new PublicationCreated($liveId, 'live-title'), 1, $liveMonth->format('Y-m-d 09:00:00.000000'));

    app(PartitionManager::class)->rotate();
    $archiveStorage->reads = 0;

    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);
    $cutoff = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $firstPage = $bulk->page('publication', $cutoff, 1);
    $secondPage = $bulk->page('publication', $cutoff, 1, $firstPage->nextCursor);
    $chunks = iterator_to_array($bulk->findMany('publication', $cutoff, chunkSize: 1), false);

    expect($firstPage->items)->toHaveCount(1)
        ->and($firstPage->items[0]->aggregateId)->toBe($archivedId)
        ->and($firstPage->items[0]->state->title)->toBe('archived-corrected')
        ->and($firstPage->nextCursor)->not->toBeNull()
        ->and($secondPage->items)->toHaveCount(1)
        ->and($secondPage->items[0]->aggregateId)->toBe($liveId)
        ->and($secondPage->nextCursor)->toBeNull()
        ->and(timeTravelCollectBulkIds($chunks))->toBe([$archivedId, $liveId])
        ->and($archiveStorage->reads)->toBe(1);
});

it('pages deeply through archived null-release aggregates without surfacing release-only archive ids', function (): void {
    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new TimeTravelInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(AggregateReconstitutor::class);
    app()->forgetInstance(AsOfQuery::class);
    app()->forgetInstance(BulkAsOfQuery::class);

    $monthAnchor = new DateTimeImmutable('first day of this month 00:00:00 UTC');
    $archivedMonth = $monthAnchor->sub(new DateInterval('P2Y'))->setTime(8, 0);
    $releaseOnlyId = '00000000-0000-7000-8000-000000000001';
    $releaseId = '00000000-0000-7000-8000-000000009999';
    $validIds = [];

    timeTravelEnsureFixtureMonth($archivedMonth);
    DB::table('releases')->insert([
        'id' => $releaseId,
        'name' => 'Archived Release Only',
        'status' => 'draft',
        'scheduled_for' => null,
        'published_at' => null,
        'cancelled_at' => null,
        'cancellation_reason' => null,
        'created_at' => '2026-05-11 00:00:00.000000',
        'updated_at' => '2026-05-11 00:00:00.000000',
    ]);

    timeTravelSeedPublicationEvent(
        $releaseOnlyId,
        new PublicationCreated($releaseOnlyId, 'draft-release-only'),
        1,
        $archivedMonth->format('Y-m-d 08:00:00.000000'),
        releaseId: $releaseId,
    );

    foreach (range(2, 13) as $index) {
        $aggregateId = sprintf('00000000-0000-7000-8000-%012d', $index);
        $validIds[] = $aggregateId;

        timeTravelSeedPublicationEvent(
            $aggregateId,
            new PublicationCreated($aggregateId, 'archived-'.$index),
            1,
            $archivedMonth->modify(sprintf('+%d minutes', $index))->format('Y-m-d H:i:s.u'),
        );
    }

    app(PartitionManager::class)->rotate();
    $archiveStorage->reads = 0;

    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);
    $cutoff = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $collectedIds = [];
    $cursor = null;
    $pageCount = 0;

    do {
        $page = $bulk->page('publication', $cutoff, 3, $cursor);
        $pageCount++;

        foreach ($page->items as $item) {
            $collectedIds[] = $item->aggregateId;
        }

        $cursor = $page->nextCursor;
    } while ($cursor !== null);

    $chunks = iterator_to_array($bulk->findMany('publication', $cutoff, chunkSize: 3), false);

    expect($pageCount)->toBe(4)
        ->and($collectedIds)->toBe($validIds)
        ->and(timeTravelCollectBulkIds($chunks))->toBe($validIds)
        ->and(in_array($releaseOnlyId, $collectedIds, true))->toBeFalse()
        ->and($archiveStorage->reads)->toBe(1);
});

it('keeps legacy archived null-release partitions discoverable before maintenance backfill runs', function (): void {
    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new TimeTravelInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(AggregateReconstitutor::class);
    app()->forgetInstance(AsOfQuery::class);
    app()->forgetInstance(BulkAsOfQuery::class);

    $monthAnchor = new DateTimeImmutable('first day of this month 00:00:00 UTC');
    $archivedMonth = $monthAnchor->sub(new DateInterval('P2Y'))->setTime(8, 0);
    $aggregateId = '00000000-0000-7000-8000-000000000101';

    timeTravelEnsureFixtureMonth($archivedMonth);
    timeTravelSeedPublicationEvent(
        $aggregateId,
        new PublicationCreated($aggregateId, 'legacy-index'),
        1,
        $archivedMonth->format('Y-m-d 08:00:00.000000'),
    );

    app(PartitionManager::class)->rotate();

    $partitionKey = PartitionMonth::fromDateTime($archivedMonth)->key;
    timeTravelStripScopedArchiveSearchIndex($partitionKey);

    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(BulkAsOfQuery::class);
    $archiveStorage->reads = 0;
    $archiveStorage->manifestReads = 0;

    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);
    $cutoff = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $firstPage = $bulk->page('publication', $cutoff, 1);
    $chunks = iterator_to_array($bulk->findMany('publication', $cutoff, chunkSize: 1), false);

    $legacySearchIndex = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $partitionKey)
        ->value('search_index');
    $decodedLegacySearchIndex = is_string($legacySearchIndex)
        ? json_decode($legacySearchIndex, true, flags: JSON_THROW_ON_ERROR)
        : (array) $legacySearchIndex;

    expect($firstPage->items)->toHaveCount(1)
        ->and($firstPage->items[0]->aggregateId)->toBe($aggregateId)
        ->and($firstPage->nextCursor)->toBeNull()
        ->and(timeTravelCollectBulkIds($chunks))->toBe([$aggregateId])
        ->and($archiveStorage->reads)->toBe(1)
        ->and($archiveStorage->manifestReads)->toBe(2)
        ->and(array_key_exists('release_scopes', $decodedLegacySearchIndex))->toBeFalse();
});

it('fails before archived-row hydration when both the partition row and embedded archive manifest are legacy', function (): void {
    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new TimeTravelInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(AggregateReconstitutor::class);
    app()->forgetInstance(AsOfQuery::class);
    app()->forgetInstance(BulkAsOfQuery::class);

    $monthAnchor = new DateTimeImmutable('first day of this month 00:00:00 UTC');
    $archivedMonth = $monthAnchor->sub(new DateInterval('P2Y'))->setTime(8, 0);
    $aggregateId = '00000000-0000-7000-8000-000000000131';

    timeTravelEnsureFixtureMonth($archivedMonth);
    timeTravelSeedPublicationEvent(
        $aggregateId,
        new PublicationCreated($aggregateId, 'legacy-manifest'),
        1,
        $archivedMonth->format('Y-m-d 08:00:00.000000'),
    );

    app(PartitionManager::class)->rotate();

    $partitionKey = PartitionMonth::fromDateTime($archivedMonth)->key;
    timeTravelStripScopedArchiveSearchIndex($partitionKey);
    timeTravelStripScopedArchiveManifestSearchIndex($partitionKey);

    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(BulkAsOfQuery::class);
    $archiveStorage->reads = 0;
    $archiveStorage->manifestReads = 0;

    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);
    $cutoff = new DateTimeImmutable('now', new DateTimeZone('UTC'));

    expect(fn () => $bulk->page('publication', $cutoff, 1))
        ->toThrow(LogicException::class);

    expect(fn () => iterator_to_array($bulk->findMany('publication', $cutoff, chunkSize: 1), false))
        ->toThrow(LogicException::class);

    expect($archiveStorage->reads)->toBe(0)
        ->and($archiveStorage->manifestReads)->toBe(2);
});

it('keeps mixed legacy archived partitions discoverable for null-release bulk reads before maintenance backfill runs', function (): void {
    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new TimeTravelInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(AggregateReconstitutor::class);
    app()->forgetInstance(AsOfQuery::class);
    app()->forgetInstance(BulkAsOfQuery::class);

    $monthAnchor = new DateTimeImmutable('first day of this month 00:00:00 UTC');
    $archivedMonth = $monthAnchor->sub(new DateInterval('P2Y'))->setTime(8, 0);
    $visibleId = '00000000-0000-7000-8000-000000000111';
    $releaseOnlyId = '00000000-0000-7000-8000-000000000222';
    $releaseId = '00000000-0000-7000-8000-000000009997';

    timeTravelEnsureFixtureMonth($archivedMonth);
    DB::table('releases')->insert([
        'id' => $releaseId,
        'name' => 'Mixed Legacy Release',
        'status' => 'draft',
        'scheduled_for' => null,
        'published_at' => null,
        'cancelled_at' => null,
        'cancellation_reason' => null,
        'created_at' => '2026-05-11 00:00:00.000000',
        'updated_at' => '2026-05-11 00:00:00.000000',
    ]);

    timeTravelSeedPublicationEvent(
        $visibleId,
        new PublicationCreated($visibleId, 'mixed-visible'),
        1,
        $archivedMonth->format('Y-m-d 08:00:00.000000'),
    );
    timeTravelSeedPublicationEvent(
        $releaseOnlyId,
        new PublicationCreated($releaseOnlyId, 'mixed-release-only'),
        1,
        $archivedMonth->modify('+1 minute')->format('Y-m-d H:i:s.u'),
        releaseId: $releaseId,
    );

    app(PartitionManager::class)->rotate();

    $partitionKey = PartitionMonth::fromDateTime($archivedMonth)->key;
    timeTravelStripScopedArchiveSearchIndex($partitionKey);

    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(BulkAsOfQuery::class);
    $archiveStorage->reads = 0;
    $archiveStorage->manifestReads = 0;

    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);
    $cutoff = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $page = $bulk->page('publication', $cutoff, 10);
    $chunks = iterator_to_array($bulk->findMany('publication', $cutoff, chunkSize: 10), false);

    $legacySearchIndex = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $partitionKey)
        ->value('search_index');
    $decodedLegacySearchIndex = is_string($legacySearchIndex)
        ? json_decode($legacySearchIndex, true, flags: JSON_THROW_ON_ERROR)
        : (array) $legacySearchIndex;

    expect($page->items)->toHaveCount(1)
        ->and($page->items[0]->aggregateId)->toBe($visibleId)
        ->and($page->nextCursor)->toBeNull()
        ->and(timeTravelCollectBulkIds($chunks))->toBe([$visibleId])
        ->and($archiveStorage->reads)->toBe(1)
        ->and($archiveStorage->manifestReads)->toBe(2)
        ->and(array_key_exists('release_scopes', $decodedLegacySearchIndex))->toBeFalse();
});

it('normal rotation backfills legacy archived search indexes before repeated bulk pages reuse them', function (): void {
    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new TimeTravelInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(AggregateReconstitutor::class);
    app()->forgetInstance(AsOfQuery::class);
    app()->forgetInstance(BulkAsOfQuery::class);

    $monthAnchor = new DateTimeImmutable('first day of this month 00:00:00 UTC');
    $archivedMonth = $monthAnchor->sub(new DateInterval('P2Y'))->setTime(8, 0);
    $hiddenArchivedMonthOne = $monthAnchor->sub(new DateInterval('P3Y'))->setTime(8, 0);
    $hiddenArchivedMonthTwo = $monthAnchor->sub(new DateInterval('P4Y'))->setTime(8, 0);
    $aggregateId = '00000000-0000-7000-8000-000000000101';

    timeTravelEnsureFixtureMonth($archivedMonth);
    timeTravelEnsureFixtureMonth($hiddenArchivedMonthOne);
    timeTravelEnsureFixtureMonth($hiddenArchivedMonthTwo);
    timeTravelSeedPublicationEvent(
        $aggregateId,
        new PublicationCreated($aggregateId, 'legacy-index'),
        1,
        $archivedMonth->format('Y-m-d 08:00:00.000000'),
    );
    app(EventStore::class)->append(
        new PublicationCreated('00000000-0000-7000-8000-000000000201', 'hidden-one'),
        'hidden-publication',
        '00000000-0000-7000-8000-000000000201',
        0,
        new AppendContext(
            effectiveAt: $hiddenArchivedMonthOne,
            recordedAt: $hiddenArchivedMonthOne,
        ),
    );
    app(EventStore::class)->append(
        new PublicationCreated('00000000-0000-7000-8000-000000000202', 'hidden-two'),
        'hidden-publication',
        '00000000-0000-7000-8000-000000000202',
        0,
        new AppendContext(
            effectiveAt: $hiddenArchivedMonthTwo,
            recordedAt: $hiddenArchivedMonthTwo,
        ),
    );

    app(PartitionManager::class)->rotate();

    $partitionKeys = [
        PartitionMonth::fromDateTime($archivedMonth)->key,
        PartitionMonth::fromDateTime($hiddenArchivedMonthOne)->key,
        PartitionMonth::fromDateTime($hiddenArchivedMonthTwo)->key,
    ];

    foreach ($partitionKeys as $partitionKey) {
        timeTravelStripScopedArchiveSearchIndex($partitionKey);
    }

    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(BulkAsOfQuery::class);
    $archiveStorage->reads = 0;
    $archiveStorage->manifestReads = 0;

    Artisan::call('photon:partitions:rotate', ['--json' => true]);
    $commandPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $readsDuringRotation = $archiveStorage->reads;
    $upgradedSearchIndex = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $partitionKeys[0])
        ->value('search_index');
    $hiddenSearchIndexOne = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $partitionKeys[1])
        ->value('search_index');
    $hiddenSearchIndexTwo = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $partitionKeys[2])
        ->value('search_index');

    $decodedUpgradedSearchIndex = is_string($upgradedSearchIndex)
        ? json_decode($upgradedSearchIndex, true, flags: JSON_THROW_ON_ERROR)
        : (array) $upgradedSearchIndex;
    $decodedHiddenSearchIndexOne = is_string($hiddenSearchIndexOne)
        ? json_decode($hiddenSearchIndexOne, true, flags: JSON_THROW_ON_ERROR)
        : (array) $hiddenSearchIndexOne;
    $decodedHiddenSearchIndexTwo = is_string($hiddenSearchIndexTwo)
        ? json_decode($hiddenSearchIndexTwo, true, flags: JSON_THROW_ON_ERROR)
        : (array) $hiddenSearchIndexTwo;

    expect($commandPayload['healthy'] ?? null)->toBeTrue()
        ->and($commandPayload['backfilled_legacy_archive_indexes'] ?? null)->toBe(3)
        ->and($readsDuringRotation)->toBe(3)
        ->and($decodedUpgradedSearchIndex['null_release_aggregate_ids_by_type']['publication'] ?? null)->toBe([$aggregateId])
        ->and($decodedUpgradedSearchIndex['release_scopes'] ?? null)->toContain('null')
        ->and($decodedHiddenSearchIndexOne['release_scopes'] ?? null)->toContain('null')
        ->and($decodedHiddenSearchIndexTwo['release_scopes'] ?? null)->toContain('null');

    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(BulkAsOfQuery::class);
    $archiveStorage->reads = 0;

    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);
    $cutoff = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $firstPage = $bulk->page('publication', $cutoff, 1);
    $readsAfterFirstPage = $archiveStorage->reads;
    $secondPage = $bulk->page('publication', $cutoff, 1);

    expect($firstPage->items)->toHaveCount(1)
        ->and($firstPage->items[0]->aggregateId)->toBe($aggregateId)
        ->and($readsAfterFirstPage)->toBe(1)
        ->and($archiveStorage->manifestReads)->toBe(0)
        ->and($secondPage->items)->toHaveCount(1)
        ->and($archiveStorage->reads)->toBe(1);
});

it('keeps many same-type legacy release-only partitions off the archived payload path during null-release bulk reads', function (): void {
    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new TimeTravelInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(AggregateReconstitutor::class);
    app()->forgetInstance(AsOfQuery::class);
    app()->forgetInstance(BulkAsOfQuery::class);

    $monthAnchor = new DateTimeImmutable('first day of this month 00:00:00 UTC');
    $releaseOnlyMonths = [
        $monthAnchor->sub(new DateInterval('P7Y'))->setTime(8, 0),
        $monthAnchor->sub(new DateInterval('P6Y'))->setTime(8, 0),
        $monthAnchor->sub(new DateInterval('P5Y'))->setTime(8, 0),
        $monthAnchor->sub(new DateInterval('P4Y'))->setTime(8, 0),
        $monthAnchor->sub(new DateInterval('P3Y'))->setTime(8, 0),
    ];
    $visibleMonth = $monthAnchor->sub(new DateInterval('P2Y'))->setTime(8, 0);
    $releaseId = '00000000-0000-7000-8000-000000009998';

    foreach ($releaseOnlyMonths as $releaseOnlyMonth) {
        timeTravelEnsureFixtureMonth($releaseOnlyMonth);
    }

    timeTravelEnsureFixtureMonth($visibleMonth);
    DB::table('releases')->insert([
        'id' => $releaseId,
        'name' => 'Legacy Release Only',
        'status' => 'draft',
        'scheduled_for' => null,
        'published_at' => null,
        'cancelled_at' => null,
        'cancellation_reason' => null,
        'created_at' => '2026-05-11 00:00:00.000000',
        'updated_at' => '2026-05-11 00:00:00.000000',
    ]);

    foreach ($releaseOnlyMonths as $index => $releaseOnlyMonth) {
        $releaseOnlyId = sprintf('00000000-0000-7000-8000-%012d', $index + 101);

        timeTravelSeedPublicationEvent(
            $releaseOnlyId,
            new PublicationCreated($releaseOnlyId, 'legacy-release-only-'.$index),
            1,
            $releaseOnlyMonth->format('Y-m-d 08:00:00.000000'),
            releaseId: $releaseId,
        );
    }

    $visibleId = '00000000-0000-7000-8000-000000000202';
    timeTravelSeedPublicationEvent(
        $visibleId,
        new PublicationCreated($visibleId, 'visible-null-release'),
        1,
        $visibleMonth->format('Y-m-d 08:00:00.000000'),
    );

    app(PartitionManager::class)->rotate();

    $releaseOnlyPartitionKeys = [];

    foreach ($releaseOnlyMonths as $releaseOnlyMonth) {
        $releaseOnlyPartitionKey = PartitionMonth::fromDateTime($releaseOnlyMonth)->key;
        $releaseOnlyPartitionKeys[] = $releaseOnlyPartitionKey;
        timeTravelStripScopedArchiveSearchIndex($releaseOnlyPartitionKey);
    }

    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(BulkAsOfQuery::class);
    $archiveStorage->reads = 0;
    $archiveStorage->manifestReads = 0;

    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);
    $cutoff = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $page = $bulk->page('publication', $cutoff, 1);
    $chunks = iterator_to_array($bulk->findMany('publication', $cutoff, chunkSize: 1), false);

    $legacySearchIndexes = DB::table(PartitionManager::TABLE)
        ->whereIn('partition_key', $releaseOnlyPartitionKeys)
        ->orderBy('partition_key')
        ->pluck('search_index', 'partition_key')
        ->all();

    expect($page->items)->toHaveCount(1)
        ->and($page->items[0]->aggregateId)->toBe($visibleId)
        ->and($page->nextCursor)->toBeNull()
        ->and(timeTravelCollectBulkIds($chunks))->toBe([$visibleId])
        ->and($archiveStorage->reads)->toBe(1)
        ->and($archiveStorage->manifestReads)->toBe(count($releaseOnlyPartitionKeys) * 2);

    foreach ($releaseOnlyPartitionKeys as $releaseOnlyPartitionKey) {
        $releaseOnlySearchIndex = $legacySearchIndexes[$releaseOnlyPartitionKey] ?? null;
        $decodedReleaseOnlySearchIndex = is_string($releaseOnlySearchIndex)
            ? json_decode($releaseOnlySearchIndex, true, flags: JSON_THROW_ON_ERROR)
            : (array) $releaseOnlySearchIndex;

        expect(array_key_exists('release_scopes', $decodedReleaseOnlySearchIndex))->toBeFalse();
    }
});

it('does not read archived payload rows when an archived cutoff qualifies no aggregates', function (): void {
    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new TimeTravelInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(AggregateReconstitutor::class);
    app()->forgetInstance(AsOfQuery::class);
    app()->forgetInstance(BulkAsOfQuery::class);

    $monthAnchor = new DateTimeImmutable('first day of this month 00:00:00 UTC');
    $olderArchivedMonth = $monthAnchor->sub(new DateInterval('P3Y'))->setTime(8, 0);
    $newerArchivedMonth = $monthAnchor->sub(new DateInterval('P2Y'))->setTime(9, 0);

    timeTravelEnsureFixtureMonth($olderArchivedMonth);
    timeTravelEnsureFixtureMonth($newerArchivedMonth);

    foreach (range(1, 3) as $index) {
        $aggregateId = sprintf('00000000-0000-7000-8000-%012d', $index);
        timeTravelSeedPublicationEvent(
            $aggregateId,
            new PublicationCreated($aggregateId, 'older-'.$index),
            1,
            $olderArchivedMonth->modify(sprintf('+%d minutes', $index))->format('Y-m-d H:i:s.u'),
        );
    }

    foreach (range(4, 6) as $index) {
        $aggregateId = sprintf('00000000-0000-7000-8000-%012d', $index);
        timeTravelSeedPublicationEvent(
            $aggregateId,
            new PublicationCreated($aggregateId, 'newer-'.$index),
            1,
            $newerArchivedMonth->modify(sprintf('+%d minutes', $index))->format('Y-m-d H:i:s.u'),
        );
    }

    app(PartitionManager::class)->rotate();
    $archiveStorage->reads = 0;

    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);
    $earlyCutoff = $olderArchivedMonth->modify('-1 minute');
    $page = $bulk->page('publication', $earlyCutoff, 1);
    $chunks = iterator_to_array($bulk->findMany('publication', $earlyCutoff, chunkSize: 1), false);

    expect($page->items)->toBe([])
        ->and($page->nextCursor)->toBeNull()
        ->and($chunks)->toBe([])
        ->and($archiveStorage->reads)->toBe(0);
});

it('does not emit a continuation cursor for an unreconstructable aggregate type', function (): void {
    /** @var BulkAsOfQuery $bulk */
    $bulk = app(BulkAsOfQuery::class);

    $aggregateId = '00000000-0000-7000-8000-000000000010';
    app(EventStore::class)->append(
        new PublicationCreated($aggregateId, 'hidden'),
        'hidden-publication',
        $aggregateId,
        0,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2026-05-11 10:00:00.000000', new DateTimeZone('UTC')),
            recordedAt: new DateTimeImmutable('2026-05-11 10:00:00.000000', new DateTimeZone('UTC')),
        ),
    );

    $page = $bulk->page(
        'hidden-publication',
        new DateTimeImmutable('2026-05-11 10:10:00.000000', new DateTimeZone('UTC')),
        1,
    );

    expect($page->items)->toBe([])
        ->and($page->nextCursor)->toBeNull()
        ->and(iterator_to_array(
            $bulk->findMany(
                'hidden-publication',
                new DateTimeImmutable('2026-05-11 10:10:00.000000', new DateTimeZone('UTC')),
                chunkSize: 1,
            ),
            false,
        ))->toBe([]);
});
