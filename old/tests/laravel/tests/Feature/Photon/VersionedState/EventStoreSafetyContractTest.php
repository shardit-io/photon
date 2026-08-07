<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Events\DocumentBodyProvisioned;
use Init\Photon\Pages\Projectors\DocumentProjector;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Archive\ArchiveStorage;
use Init\Photon\VersionedState\Archive\FilesystemArchiveStorage;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\ColdStorageMover;
use Init\Photon\VersionedState\Async\AggregateStateReadBarrier;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\Async\PartitionMonth;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\History\OrderedEventRowSource;
use Init\Photon\VersionedState\Operations\OperationInverseRegistry;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\SnapshottableProfileAggregate;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationAggregate;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationCreated;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationHealthChecked;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationRetitled;

class EventStoreSafetyContractReadModel extends Model
{
    protected $table = 'event_store_safety_contract_read_models';

    protected $guarded = [];

    public $timestamps = false;

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';
}

final class EventStoreSafetyInstrumentedArchiveStorage implements ArchiveStorage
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
    Schema::create('event_store_safety_contract_read_models', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->timestamp('updated_at', 6)->nullable();
    });

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);

    /** @var AggregateRegistry $aggregates */
    $aggregates = app(AggregateRegistry::class);
    $aggregates->register('profile', SnapshottableProfileAggregate::class);

    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(AsyncProjectorRegistry::class);
    app()->forgetInstance(ArchiveStorage::class);
    app()->forgetInstance(FilesystemArchiveStorage::class);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(CausationContext::class);
    app()->bind(ProjectorRegistry::class, static fn (): ProjectorRegistry => new ProjectorRegistry);
});

afterEach(function (): void {
    Schema::dropIfExists('event_store_safety_contract_read_models');
});

function safetyEventStore(int $threshold, ?AsyncProjectorRegistry $asyncProjectors = null): EventStore
{
    return new EventStore(
        app('db')->connection(),
        app(Serializer::class),
        app(StoredEventHydrator::class),
        new ProjectorRegistry,
        app(ProjectorContext::class),
        new ReleaseAggregateVersionStore(app('db')->connection()),
        app(SnapshotStore::class),
        app(AggregateRegistry::class),
        app(CausationContext::class),
        new OperationInverseRegistry,
        app(PersistedEventSagaStarter::class),
        $threshold,
        asyncProjectors: $asyncProjectors,
    );
}

function orderedRowsEventStore(int $threshold): EventStore
{
    return new EventStore(
        app('db')->connection(),
        app(Serializer::class),
        app(StoredEventHydrator::class),
        new ProjectorRegistry,
        app(ProjectorContext::class),
        new ReleaseAggregateVersionStore(app('db')->connection()),
        app(SnapshotStore::class),
        app(AggregateRegistry::class),
        app(CausationContext::class),
        new OperationInverseRegistry,
        app(PersistedEventSagaStarter::class),
        $threshold,
        asyncProjectors: app(AsyncProjectorRegistry::class),
        rows: app(OrderedEventRowSource::class),
        partitions: app(PartitionManager::class),
    );
}

function registerPublicationFixtures(): void
{
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(PublicationCreated::class);
    $types->register(PublicationRetitled::class);
    $types->register(PublicationHealthChecked::class);

    /** @var AggregateRegistry $aggregates */
    $aggregates = app(AggregateRegistry::class);
    $aggregates->register('publication', PublicationAggregate::class);
}

function appendAt(
    EventStore $store,
    \Init\Photon\VersionedState\Event $event,
    string $aggregateType,
    string $aggregateId,
    ?int $expectedAggregateVersion,
    string $recordedAt,
): void {
    $timestamp = new \DateTimeImmutable($recordedAt, new \DateTimeZone('UTC'));

    $store->append(
        $event,
        $aggregateType,
        $aggregateId,
        $expectedAggregateVersion,
        new AppendContext(
            effectiveAt: $timestamp,
            recordedAt: $timestamp,
        ),
    );
}

function safetyEnsureFixtureMonth(\DateTimeImmutable $recordedAt): void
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

it('rejects optimistic concurrency arguments for CRDT aggregates before persistence', function (): void {
    $store = safetyEventStore(100);
    $aggregateId = (string) Str::uuid7();

    expect(fn () => $store->append(
        new DocumentBodyProvisioned('unsafe-body'),
        DocumentBody::TYPE,
        $aggregateId,
        expectedAggregateVersion: 0,
    ))->toThrow(LogicException::class, 'expectedAggregateVersion must be null');

    expect(DB::table('photon_events')->where('aggregate_id', $aggregateId)->count())->toBe(0)
        ->and(DB::table('photon_event_write_guards')->where('guard_aggregate_id', $aggregateId)->count())->toBe(0)
        ->and(DB::table('event_outbox')->where('aggregate_id', $aggregateId)->count())->toBe(0);
});

it('writes recurring lazy snapshots at exact threshold multiples', function (): void {
    $store = safetyEventStore(3);
    $aggregateId = (string) Str::uuid7();

    $store->append(new ProfileCreated($aggregateId, 'v1'), 'profile', $aggregateId, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($aggregateId, 'v2'), 'profile', $aggregateId, expectedAggregateVersion: 1);
    $store->append(new ProfileRenamed($aggregateId, 'v3'), 'profile', $aggregateId, expectedAggregateVersion: 2);
    $store->append(new ProfileRenamed($aggregateId, 'v4'), 'profile', $aggregateId, expectedAggregateVersion: 3);
    $store->append(new ProfileRenamed($aggregateId, 'v5'), 'profile', $aggregateId, expectedAggregateVersion: 4);
    $store->append(new ProfileRenamed($aggregateId, 'v6'), 'profile', $aggregateId, expectedAggregateVersion: 5);

    $snapshotVersions = DB::table('aggregate_snapshots')
        ->where('aggregate_type', 'profile')
        ->where('aggregate_id', $aggregateId)
        ->orderBy('at_aggregate_version')
        ->pluck('at_aggregate_version')
        ->map(fn (mixed $version): int => (int) $version)
        ->all();

    expect($snapshotVersions)->toBe([3, 6]);
});

it('preserves same-version internal events when recurring snapshots rebuild from an earlier snapshot', function (): void {
    registerPublicationFixtures();

    $store = safetyEventStore(2);
    $aggregateId = (string) Str::uuid7();

    appendAt($store, new PublicationCreated($aggregateId, 'v1'), 'publication', $aggregateId, 0, '2026-05-20 10:00:00.000000');
    appendAt($store, new PublicationRetitled('v2'), 'publication', $aggregateId, 1, '2026-05-20 10:01:00.000000');
    appendAt($store, new PublicationHealthChecked('ok'), 'publication', $aggregateId, 2, '2026-05-20 10:02:00.000000');
    appendAt($store, new PublicationRetitled('v3'), 'publication', $aggregateId, 2, '2026-05-20 10:03:00.000000');
    appendAt($store, new PublicationRetitled('v4'), 'publication', $aggregateId, 3, '2026-05-20 10:04:00.000000');

    $latestSnapshot = app(SnapshotStore::class)->loadLatestValid('publication', $aggregateId);
    $latestSnapshotPayload = $latestSnapshot?->payload ?? [];

    expect($latestSnapshot)->not->toBeNull()
        ->and($latestSnapshot?->atAggregateVersion)->toBe(4)
        ->and($latestSnapshotPayload['health_check'] ?? null)->toBe('ok')
        ->and(DB::table('aggregate_snapshots')
            ->where('aggregate_type', 'publication')
            ->where('aggregate_id', $aggregateId)
            ->count())->toBe(2);
});

it('preserves same-version internal events on the ordered-row-source snapshot suffix path', function (): void {
    registerPublicationFixtures();

    $store = orderedRowsEventStore(2);
    $aggregateId = (string) Str::uuid7();

    appendAt($store, new PublicationCreated($aggregateId, 'v1'), 'publication', $aggregateId, 0, '2026-05-20 12:00:00.000000');
    appendAt($store, new PublicationRetitled('v2'), 'publication', $aggregateId, 1, '2026-05-20 12:01:00.000000');
    appendAt($store, new PublicationHealthChecked('ok'), 'publication', $aggregateId, 2, '2026-05-20 12:02:00.000000');
    appendAt($store, new PublicationRetitled('v3'), 'publication', $aggregateId, 2, '2026-05-20 12:03:00.000000');
    appendAt($store, new PublicationRetitled('v4'), 'publication', $aggregateId, 3, '2026-05-20 12:04:00.000000');

    $latestSnapshot = app(SnapshotStore::class)->loadLatestValid('publication', $aggregateId);
    $latestSnapshotPayload = $latestSnapshot?->payload ?? [];

    expect($latestSnapshot)->not->toBeNull()
        ->and($latestSnapshot?->atAggregateVersion)->toBe(4)
        ->and($latestSnapshotPayload['health_check'] ?? null)->toBe('ok')
        ->and(DB::table('aggregate_snapshots')
            ->where('aggregate_type', 'publication')
            ->where('aggregate_id', $aggregateId)
            ->count())->toBe(2);
});

it('bounds recurring snapshot suffix reads on the ordered-row-source path used in production', function (): void {
    $store = orderedRowsEventStore(2);
    $aggregateId = (string) Str::uuid7();

    appendAt($store, new ProfileCreated($aggregateId, 'v1'), 'profile', $aggregateId, 0, '2026-05-20 11:00:00.000000');
    appendAt($store, new ProfileRenamed($aggregateId, 'v2'), 'profile', $aggregateId, 1, '2026-05-20 11:01:00.000000');

    $firstSnapshot = app(SnapshotStore::class)->loadLatestValid('profile', $aggregateId);

    appendAt($store, new ProfileRenamed($aggregateId, 'v3'), 'profile', $aggregateId, 2, '2026-05-20 11:02:00.000000');

    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        appendAt($store, new ProfileRenamed($aggregateId, 'v4'), 'profile', $aggregateId, 3, '2026-05-20 11:03:00.500000');
    } finally {
        $queries = collect(DB::getQueryLog());
        DB::disableQueryLog();
    }

    expect($firstSnapshot)->not->toBeNull();

    $snapshotReads = $queries->filter(function (array $entry): bool {
        $sql = strtolower((string) ($entry['query'] ?? ''));

        return str_starts_with(ltrim($sql), 'select')
            && str_contains($sql, 'from "aggregate_snapshots"');
    });

    $boundedSuffixReads = $queries->filter(function (array $entry) use ($aggregateId): bool {
        $sql = strtolower((string) ($entry['query'] ?? ''));
        $bindings = array_values($entry['bindings'] ?? []);

        return str_starts_with(ltrim($sql), 'select')
            && str_contains($sql, 'from "photon_events"')
            && str_contains($sql, '"append_order" > ?')
            && ($bindings[0] ?? null) === 'profile'
            && ($bindings[1] ?? null) === $aggregateId
            && isset($bindings[2]);
    });

    $fullStreamReads = $queries->filter(function (array $entry) use ($aggregateId): bool {
        $sql = strtolower((string) ($entry['query'] ?? ''));
        $bindings = array_values($entry['bindings'] ?? []);

        return str_starts_with(ltrim($sql), 'select')
            && str_contains($sql, 'from "photon_events"')
            && str_contains($sql, 'order by "append_order" asc')
            && $bindings !== []
            && $bindings[0] === 'profile'
            && ($bindings[1] ?? null) === $aggregateId
            && ! str_contains($sql, '"append_order" > ?');
    });

    $latestSnapshot = app(SnapshotStore::class)->loadLatestValid('profile', $aggregateId);
    $latestSnapshotPayload = $latestSnapshot?->payload ?? [];

    expect($firstSnapshot)->not->toBeNull()
        ->and($snapshotReads)->toHaveCount(1)
        ->and($boundedSuffixReads)->toHaveCount(1)
        ->and($fullStreamReads)->toBeEmpty()
        ->and($latestSnapshot)->not->toBeNull()
        ->and($latestSnapshot?->atAggregateVersion)->toBe(4)
        ->and($latestSnapshotPayload['name'] ?? null)->toBe('v4');
});

it('skips archived partitions that are wholly below the recurring snapshot boundary', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        test()->markTestSkipped('Archived recurring-snapshot coverage requires PostgreSQL partitions.');
    }

    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new EventStoreSafetyInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(FilesystemArchiveStorage::class);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(EventStore::class);

    $archivedMonth = (new \DateTimeImmutable('first day of this month 00:00:00 UTC'))
        ->sub(new \DateInterval('P2Y'))
        ->setTime(8, 0);
    $aggregateId = (string) Str::uuid7();

    safetyEnsureFixtureMonth($archivedMonth);

    $store = orderedRowsEventStore(2);

    appendAt($store, new ProfileCreated($aggregateId, 'legacy-v1'), 'profile', $aggregateId, 0, $archivedMonth->format('Y-m-d 08:00:00.000000'));
    appendAt($store, new ProfileRenamed($aggregateId, 'legacy-v2'), 'profile', $aggregateId, 1, $archivedMonth->format('Y-m-d 08:01:00.000000'));

    $firstSnapshot = app(SnapshotStore::class)->loadLatestValid('profile', $aggregateId);
    $firstBoundaryAppendOrder = (int) DB::table('photon_event_write_guards')
        ->where('bumps_aggregate_version', true)
        ->where('guard_aggregate_type', 'profile')
        ->where('guard_aggregate_id', $aggregateId)
        ->where('guard_aggregate_version', 2)
        ->value('append_order');

    app(PartitionManager::class)->rotate();

    $archivedPartitionKey = PartitionMonth::fromDateTime($archivedMonth)->key;
    $archivedState = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $archivedPartitionKey)
        ->first(['state', 'max_append_order']);

    $archiveStorage->reads = 0;
    $archiveStorage->manifestReads = 0;
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(EventStore::class);

    $store = orderedRowsEventStore(2);

    appendAt($store, new ProfileRenamed($aggregateId, 'current-v3'), 'profile', $aggregateId, 2, '2026-05-20 13:00:00.000000');
    appendAt($store, new ProfileRenamed($aggregateId, 'current-v4'), 'profile', $aggregateId, 3, '2026-05-20 13:01:00.000000');

    $latestSnapshot = app(SnapshotStore::class)->loadLatestValid('profile', $aggregateId);
    $latestSnapshotPayload = $latestSnapshot?->payload ?? [];

    expect($firstSnapshot)->not->toBeNull()
        ->and($firstSnapshot?->atAggregateVersion)->toBe(2)
        ->and($firstBoundaryAppendOrder)->toBeGreaterThan(0)
        ->and($archivedState)->not->toBeNull()
        ->and($archivedState?->state)->toBe('archived')
        ->and((int) ($archivedState?->max_append_order ?? 0))->toBe($firstBoundaryAppendOrder)
        ->and($archiveStorage->reads)->toBe(0)
        ->and($archiveStorage->manifestReads)->toBe(0)
        ->and($latestSnapshot)->not->toBeNull()
        ->and($latestSnapshot?->atAggregateVersion)->toBe(4)
        ->and($latestSnapshotPayload['name'] ?? null)->toBe('current-v4');
});

it('repopulates missing archived append-order bounds from archived rows before recurring snapshot reads', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        test()->markTestSkipped('Legacy archived-bound normalization coverage requires PostgreSQL partitions.');
    }

    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new EventStoreSafetyInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(FilesystemArchiveStorage::class);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(EventStore::class);

    $archivedMonth = (new \DateTimeImmutable('first day of this month 00:00:00 UTC'))
        ->sub(new \DateInterval('P2Y'))
        ->setTime(9, 0);
    $aggregateId = (string) Str::uuid7();

    safetyEnsureFixtureMonth($archivedMonth);

    $store = orderedRowsEventStore(2);

    appendAt($store, new ProfileCreated($aggregateId, 'legacy-v1'), 'profile', $aggregateId, 0, $archivedMonth->format('Y-m-d 09:00:00.000000'));
    appendAt($store, new ProfileRenamed($aggregateId, 'legacy-v2'), 'profile', $aggregateId, 1, $archivedMonth->format('Y-m-d 09:01:00.000000'));

    $firstBoundaryAppendOrder = (int) DB::table('photon_event_write_guards')
        ->where('bumps_aggregate_version', true)
        ->where('guard_aggregate_type', 'profile')
        ->where('guard_aggregate_id', $aggregateId)
        ->where('guard_aggregate_version', 2)
        ->value('append_order');

    app(PartitionManager::class)->rotate();

    $archivedPartitionKey = PartitionMonth::fromDateTime($archivedMonth)->key;
    DB::table(PartitionManager::TABLE)
        ->where('partition_key', $archivedPartitionKey)
        ->update([
            'min_append_order' => null,
            'max_append_order' => null,
        ]);

    $archiveStorage->reads = 0;
    $archiveStorage->manifestReads = 0;
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(EventStore::class);

    $store = orderedRowsEventStore(2);

    appendAt($store, new ProfileRenamed($aggregateId, 'current-v3'), 'profile', $aggregateId, 2, '2026-05-20 14:00:00.000000');
    appendAt($store, new ProfileRenamed($aggregateId, 'current-v4'), 'profile', $aggregateId, 3, '2026-05-20 14:01:00.000000');

    $normalizedArchivedState = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $archivedPartitionKey)
        ->first(['min_append_order', 'max_append_order']);
    $latestSnapshot = app(SnapshotStore::class)->loadLatestValid('profile', $aggregateId);
    $latestSnapshotPayload = $latestSnapshot?->payload ?? [];

    expect($firstBoundaryAppendOrder)->toBeGreaterThan(0)
        ->and($archiveStorage->reads)->toBe(1)
        ->and($archiveStorage->manifestReads)->toBe(0)
        ->and($normalizedArchivedState)->not->toBeNull()
        ->and((int) ($normalizedArchivedState?->min_append_order ?? 0))->toBeGreaterThan(0)
        ->and((int) ($normalizedArchivedState?->max_append_order ?? 0))->toBe($firstBoundaryAppendOrder)
        ->and($latestSnapshot)->not->toBeNull()
        ->and($latestSnapshot?->atAggregateVersion)->toBe(4)
        ->and($latestSnapshotPayload['name'] ?? null)->toBe('current-v4');
});

it('ignores tampered manifest bounds and falls back to archived rows for legacy snapshot pruning', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        test()->markTestSkipped('Archived-bound tamper coverage requires PostgreSQL partitions.');
    }

    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new EventStoreSafetyInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(FilesystemArchiveStorage::class);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(EventStore::class);

    $archivedMonth = (new \DateTimeImmutable('first day of this month 00:00:00 UTC'))
        ->sub(new \DateInterval('P2Y'))
        ->setTime(10, 0);
    $aggregateId = (string) Str::uuid7();

    safetyEnsureFixtureMonth($archivedMonth);

    $store = orderedRowsEventStore(2);

    appendAt($store, new ProfileCreated($aggregateId, 'legacy-v1'), 'profile', $aggregateId, 0, $archivedMonth->format('Y-m-d 10:00:00.000000'));
    appendAt($store, new ProfileRenamed($aggregateId, 'legacy-v2'), 'profile', $aggregateId, 1, $archivedMonth->format('Y-m-d 10:01:00.000000'));

    $firstBoundaryAppendOrder = (int) DB::table('photon_event_write_guards')
        ->where('bumps_aggregate_version', true)
        ->where('guard_aggregate_type', 'profile')
        ->where('guard_aggregate_id', $aggregateId)
        ->where('guard_aggregate_version', 2)
        ->value('append_order');

    app(PartitionManager::class)->rotate();

    $archivedPartitionKey = PartitionMonth::fromDateTime($archivedMonth)->key;
    $archivedState = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $archivedPartitionKey)
        ->first(['archive_path']);
    $archivePath = (string) ($archivedState?->archive_path ?? '');
    $archivePayload = json_decode(
        Storage::disk('partition-archive')->get($archivePath),
        true,
        flags: JSON_THROW_ON_ERROR,
    );
    $archivePayload['manifest']['min_append_order'] = 0;
    $archivePayload['manifest']['max_append_order'] = 0;
    Storage::disk('partition-archive')->put(
        $archivePath,
        json_encode($archivePayload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    );

    DB::table(PartitionManager::TABLE)
        ->where('partition_key', $archivedPartitionKey)
        ->update([
            'min_append_order' => null,
            'max_append_order' => null,
        ]);

    $archiveStorage->reads = 0;
    $archiveStorage->manifestReads = 0;
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(EventStore::class);

    $store = orderedRowsEventStore(2);

    appendAt($store, new ProfileRenamed($aggregateId, 'current-v3'), 'profile', $aggregateId, 2, '2026-05-20 15:00:00.000000');
    appendAt($store, new ProfileRenamed($aggregateId, 'current-v4'), 'profile', $aggregateId, 3, '2026-05-20 15:01:00.000000');

    $normalizedArchivedState = DB::table(PartitionManager::TABLE)
        ->where('partition_key', $archivedPartitionKey)
        ->first(['min_append_order', 'max_append_order']);
    $latestSnapshot = app(SnapshotStore::class)->loadLatestValid('profile', $aggregateId);
    $latestSnapshotPayload = $latestSnapshot?->payload ?? [];

    expect($firstBoundaryAppendOrder)->toBeGreaterThan(0)
        ->and($archiveStorage->reads)->toBe(1)
        ->and($archiveStorage->manifestReads)->toBe(0)
        ->and($normalizedArchivedState)->not->toBeNull()
        ->and((int) ($normalizedArchivedState?->max_append_order ?? 0))->toBe($firstBoundaryAppendOrder)
        ->and($latestSnapshot)->not->toBeNull()
        ->and($latestSnapshot?->atAggregateVersion)->toBe(4)
        ->and($latestSnapshotPayload['name'] ?? null)->toBe('current-v4');
});

it('hydrates legacy archived append-order bounds only for partitions that already match aggregate filters', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        test()->markTestSkipped('Legacy archived fan-out coverage requires PostgreSQL partitions.');
    }

    Storage::fake('partition-archive');
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    $archiveStorage = new EventStoreSafetyInstrumentedArchiveStorage(
        new FilesystemArchiveStorage((array) config('photon.versioned_state.partitions.archive_storage', [])),
    );

    app()->instance(ArchiveStorage::class, $archiveStorage);
    app()->forgetInstance(FilesystemArchiveStorage::class);
    app()->forgetInstance(ColdStorageMover::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(EventStore::class);

    $monthAnchor = new \DateTimeImmutable('first day of this month 00:00:00 UTC');
    $targetArchivedMonth = $monthAnchor->sub(new \DateInterval('P2Y'))->setTime(11, 0);
    $otherArchivedMonthOne = $monthAnchor->sub(new \DateInterval('P2Y1M'))->setTime(11, 0);
    $otherArchivedMonthTwo = $monthAnchor->sub(new \DateInterval('P2Y2M'))->setTime(11, 0);
    $targetAggregateId = (string) Str::uuid7();

    safetyEnsureFixtureMonth($targetArchivedMonth);
    safetyEnsureFixtureMonth($otherArchivedMonthOne);
    safetyEnsureFixtureMonth($otherArchivedMonthTwo);

    $store = orderedRowsEventStore(2);

    appendAt($store, new ProfileCreated($targetAggregateId, 'legacy-v1'), 'profile', $targetAggregateId, 0, $targetArchivedMonth->format('Y-m-d 11:00:00.000000'));
    appendAt($store, new ProfileRenamed($targetAggregateId, 'legacy-v2'), 'profile', $targetAggregateId, 1, $targetArchivedMonth->format('Y-m-d 11:01:00.000000'));

    $otherAggregateIdOne = (string) Str::uuid7();
    appendAt($store, new ProfileCreated($otherAggregateIdOne, 'other-v1'), 'profile', $otherAggregateIdOne, 0, $otherArchivedMonthOne->format('Y-m-d 11:00:00.000000'));
    appendAt($store, new ProfileRenamed($otherAggregateIdOne, 'other-v2'), 'profile', $otherAggregateIdOne, 1, $otherArchivedMonthOne->format('Y-m-d 11:01:00.000000'));

    $otherAggregateIdTwo = (string) Str::uuid7();
    appendAt($store, new ProfileCreated($otherAggregateIdTwo, 'third-v1'), 'profile', $otherAggregateIdTwo, 0, $otherArchivedMonthTwo->format('Y-m-d 11:00:00.000000'));
    appendAt($store, new ProfileRenamed($otherAggregateIdTwo, 'third-v2'), 'profile', $otherAggregateIdTwo, 1, $otherArchivedMonthTwo->format('Y-m-d 11:01:00.000000'));

    $targetBoundaryAppendOrder = (int) DB::table('photon_event_write_guards')
        ->where('bumps_aggregate_version', true)
        ->where('guard_aggregate_type', 'profile')
        ->where('guard_aggregate_id', $targetAggregateId)
        ->where('guard_aggregate_version', 2)
        ->value('append_order');

    app(PartitionManager::class)->rotate();

    $targetPartitionKey = PartitionMonth::fromDateTime($targetArchivedMonth)->key;
    $otherPartitionKeyOne = PartitionMonth::fromDateTime($otherArchivedMonthOne)->key;
    $otherPartitionKeyTwo = PartitionMonth::fromDateTime($otherArchivedMonthTwo)->key;

    DB::table(PartitionManager::TABLE)
        ->whereIn('partition_key', [$targetPartitionKey, $otherPartitionKeyOne, $otherPartitionKeyTwo])
        ->update([
            'min_append_order' => null,
            'max_append_order' => null,
        ]);

    $archiveStorage->reads = 0;
    $archiveStorage->manifestReads = 0;
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(EventStore::class);

    $store = orderedRowsEventStore(2);

    appendAt($store, new ProfileRenamed($targetAggregateId, 'current-v3'), 'profile', $targetAggregateId, 2, '2026-05-20 16:00:00.000000');
    appendAt($store, new ProfileRenamed($targetAggregateId, 'current-v4'), 'profile', $targetAggregateId, 3, '2026-05-20 16:01:00.000000');

    $statesByPartition = DB::table(PartitionManager::TABLE)
        ->whereIn('partition_key', [$targetPartitionKey, $otherPartitionKeyOne, $otherPartitionKeyTwo])
        ->get(['partition_key', 'min_append_order', 'max_append_order'])
        ->keyBy('partition_key');
    $latestSnapshot = app(SnapshotStore::class)->loadLatestValid('profile', $targetAggregateId);
    $latestSnapshotPayload = $latestSnapshot?->payload ?? [];

    expect($targetBoundaryAppendOrder)->toBeGreaterThan(0)
        ->and($archiveStorage->reads)->toBe(1)
        ->and($archiveStorage->manifestReads)->toBe(0)
        ->and((int) ($statesByPartition[$targetPartitionKey]?->max_append_order ?? 0))->toBe($targetBoundaryAppendOrder)
        ->and($statesByPartition[$otherPartitionKeyOne]?->max_append_order)->toBeNull()
        ->and($statesByPartition[$otherPartitionKeyTwo]?->max_append_order)->toBeNull()
        ->and($latestSnapshot)->not->toBeNull()
        ->and($latestSnapshot?->atAggregateVersion)->toBe(4)
        ->and($latestSnapshotPayload['name'] ?? null)->toBe('current-v4');
});

it('keeps non-bumping guard rows null-shaped and compatible with barrier reads', function (): void {
    $store = safetyEventStore(100, app(AsyncProjectorRegistry::class));
    $aggregateId = (string) Str::uuid7();

    $store->append(
        new DocumentBodyProvisioned('safe-body'),
        DocumentBody::TYPE,
        $aggregateId,
        expectedAggregateVersion: null,
    );

    $event = DocumentBodyApplied::forLocale(
        'en',
        'https://cdn.example.test/crdt/safe-body.json',
        12,
        hash('sha256', 'safe-body'),
    );

    $store->append($event, DocumentBody::TYPE, $aggregateId, expectedAggregateVersion: null);

    $guardRow = DB::table('photon_event_write_guards')
        ->where('event_id', $event->eventId)
        ->first([
            'bumps_aggregate_version',
            'guard_aggregate_type',
            'guard_aggregate_id',
            'guard_aggregate_version',
        ]);

    expect($guardRow)->not->toBeNull()
        ->and((bool) $guardRow->bumps_aggregate_version)->toBeFalse()
        ->and($guardRow->guard_aggregate_type)->toBeNull()
        ->and($guardRow->guard_aggregate_id)->toBeNull()
        ->and($guardRow->guard_aggregate_version)->toBeNull();

    EventStoreSafetyContractReadModel::query()->updateOrCreate(
        ['id' => $aggregateId],
        ['updated_at' => now()->addSecond()],
    );

    $barrier = new AggregateStateReadBarrier(
        app('db')->connection(),
        'event-store-safety.body',
        EventStoreSafetyContractReadModel::class,
        relevantProjectors: [DocumentProjector::class],
    );

    expect($barrier->hasSatisfied(['id' => $aggregateId], $event->eventId))->toBeTrue();
});

it('fails closed when a non-bumping guard row is corrupted at runtime', function (): void {
    $store = safetyEventStore(100, app(AsyncProjectorRegistry::class));
    $aggregateId = (string) Str::uuid7();

    $store->append(
        new DocumentBodyProvisioned('corrupt-body'),
        DocumentBody::TYPE,
        $aggregateId,
        expectedAggregateVersion: null,
    );

    $event = DocumentBodyApplied::forLocale(
        'en',
        'https://cdn.example.test/crdt/corrupt-body.json',
        20,
        hash('sha256', 'corrupt-body'),
    );

    $store->append($event, DocumentBody::TYPE, $aggregateId, expectedAggregateVersion: null);

    $barrier = new AggregateStateReadBarrier(
        app('db')->connection(),
        'event-store-safety.body',
        EventStoreSafetyContractReadModel::class,
        relevantProjectors: [DocumentProjector::class],
    );

    $assertValidGuardRow = \Closure::bind(
        function (object $row, string $eventId): void {
            $this->assertValidGuardRow($row, $eventId);
        },
        $barrier,
        $barrier,
    );

    expect(fn () => $assertValidGuardRow((object) [
        'bumps_aggregate_version' => false,
        'guard_aggregate_type' => DocumentBody::TYPE,
        'guard_aggregate_id' => $aggregateId,
        'guard_aggregate_version' => 1,
    ], $event->eventId))->toThrow(LogicException::class, 'non-bumping rows must keep the guard triplet null');
});

it('postgres schema rejects malformed null-path guard rows', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Guard triplet CHECK constraint is PostgreSQL-only.');
    }

    $eventId = (string) Str::uuid7();

    expect(fn () => DB::transaction(function () use ($eventId): void {
        DB::table('photon_event_write_guards')->insert([
            'event_id' => $eventId,
            'append_order' => 9_999_999,
            'bumps_aggregate_version' => false,
            'guard_aggregate_type' => DocumentBody::TYPE,
            'guard_aggregate_id' => (string) Str::uuid7(),
            'guard_aggregate_version' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }))->toThrow(QueryException::class, 'photon_event_write_guards_guard_triplet_check');
});
