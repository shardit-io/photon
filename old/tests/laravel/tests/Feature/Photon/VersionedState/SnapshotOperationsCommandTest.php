<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\History\OrderedEventRowSource;
use Init\Photon\VersionedState\Operations\OperationInverseRegistry;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Rebuild\OperationalGuards;
use Init\Photon\VersionedState\Rebuild\RebuildBatchResult;
use Init\Photon\VersionedState\Rebuild\RebuildDefinition;
use Init\Photon\VersionedState\Rebuild\RebuildRegistry;
use Init\Photon\VersionedState\Rebuild\SnapshotValidationMismatch;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\SnapshotCandidateStore;
use Init\Photon\VersionedState\SnapshotCapable;
use Init\Photon\VersionedState\SnapshotHistoryLoader;
use Init\Photon\VersionedState\SnapshotMaterializer;
use Init\Photon\VersionedState\SnapshotScheduleRegistrar;
use Init\Photon\VersionedState\SnapshotStore;
use Init\Photon\VersionedState\StoredEventHydrator;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;
use Tests\Feature\Photon\VersionedState\Fixtures\SnapshottableProfileAggregate;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationAggregate;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationCreated;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationHealthChecked;
use Tests\Feature\Photon\VersionedState\References\Fixtures\PublicationRetitled;

final class SnapshotUnsupportedProbeAggregate extends Aggregate
{
    public string $name = '';

    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->name = $event->name;
    }

    protected function applyProfileRenamed(ProfileRenamed $event): void
    {
        $this->name = $event->name;
    }
}

final class SnapshotSecretLeakProbeAggregate extends Aggregate implements SnapshotCapable
{
    public string $name = '';

    protected function applyProfileCreated(ProfileCreated $event): void
    {
        $this->name = $event->name;
    }

    protected function applyProfileRenamed(ProfileRenamed $event): void
    {
        $this->name = $event->name;
    }

    public function toSnapshotPayload(): array
    {
        return [
            'name' => $this->name,
            'version' => $this->version(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromSnapshotPayload(array $payload, int $schemaVersion): static
    {
        throw new RuntimeException('decryption key=supersecret');
    }

    public static function snapshotSchemaVersion(): int
    {
        return 1;
    }
}

final class SnapshotOperationsProbeDefinition implements RebuildDefinition
{
    /**
     * @param  list<SnapshotValidationMismatch>  $snapshotMismatches
     */
    public function __construct(
        private readonly string $typeName,
        private readonly array $snapshotMismatches = [],
    ) {}

    public function type(): string
    {
        return $this->typeName;
    }

    public function sourceTarget(): string
    {
        return 'v1';
    }

    public function supportedTargets(): array
    {
        return ['v2'];
    }

    public function currentLiveTarget(): string
    {
        return 'v1';
    }

    public function prepare(string $target): void {}

    public function backfill(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return new RebuildBatchResult(
            sourceHeadAppendOrder: 1,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-20T00:00:01Z'),
            appliedAppendOrder: 1,
            appliedRecordedAt: new DateTimeImmutable('2026-05-20T00:00:01Z'),
            processedEvents: 1,
            caughtUp: true,
        );
    }

    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return new RebuildBatchResult(
            sourceHeadAppendOrder: $afterAppendOrder,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-20T00:00:01Z'),
            appliedAppendOrder: $afterAppendOrder,
            appliedRecordedAt: new DateTimeImmutable('2026-05-20T00:00:01Z'),
            processedEvents: 0,
            caughtUp: true,
        );
    }

    public function swap(string $fromTarget, string $toTarget): void {}

    public function validateSnapshots(int $limit): array
    {
        return array_slice($this->snapshotMismatches, 0, $limit);
    }
}

final class ExplodingSnapshotOperationsProbeDefinition implements RebuildDefinition
{
    public function __construct(
        private readonly string $typeName,
        private readonly string $message,
    ) {}

    public function type(): string
    {
        return $this->typeName;
    }

    public function sourceTarget(): string
    {
        return 'v1';
    }

    public function supportedTargets(): array
    {
        return ['v2'];
    }

    public function currentLiveTarget(): string
    {
        return 'v1';
    }

    public function prepare(string $target): void {}

    public function backfill(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return new RebuildBatchResult(
            sourceHeadAppendOrder: 1,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-20T00:00:01Z'),
            appliedAppendOrder: 1,
            appliedRecordedAt: new DateTimeImmutable('2026-05-20T00:00:01Z'),
            processedEvents: 1,
            caughtUp: true,
        );
    }

    public function catchUp(string $target, ?int $afterAppendOrder = null): RebuildBatchResult
    {
        return new RebuildBatchResult(
            sourceHeadAppendOrder: $afterAppendOrder,
            sourceHeadRecordedAt: new DateTimeImmutable('2026-05-20T00:00:01Z'),
            appliedAppendOrder: $afterAppendOrder,
            appliedRecordedAt: new DateTimeImmutable('2026-05-20T00:00:01Z'),
            processedEvents: 0,
            caughtUp: true,
        );
    }

    public function swap(string $fromTarget, string $toTarget): void {}

    public function validateSnapshots(int $limit): array
    {
        throw new RuntimeException($this->message);
    }
}

beforeEach(function (): void {
    app()->forgetInstance(OperationalGuards::class);
    app()->forgetInstance(RebuildRegistry::class);
    app()->forgetInstance(SnapshotStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(SnapshotHistoryLoader::class);
    app()->forgetInstance(SnapshotCandidateStore::class);
    app()->forgetInstance(SnapshotMaterializer::class);
    app(EventTypeRegistry::class)->register(ProfileCreated::class);
    app(EventTypeRegistry::class)->register(ProfileRenamed::class);
    app(EventTypeRegistry::class)->register(PublicationCreated::class);
    app(EventTypeRegistry::class)->register(PublicationRetitled::class);
    app(EventTypeRegistry::class)->register(PublicationHealthChecked::class);

    app(AggregateRegistry::class)->register('snapshot_profile_probe', SnapshottableProfileAggregate::class);
    app(AggregateRegistry::class)->register('snapshot_profile_unsupported', SnapshotUnsupportedProbeAggregate::class);
    app(AggregateRegistry::class)->register('sec_leak', SnapshotSecretLeakProbeAggregate::class);
    app(AggregateRegistry::class)->register('publication', PublicationAggregate::class);
});

function snapshotOperationsEventStore(int $threshold): EventStore
{
    config()->set('photon.versioned_state.snapshot_threshold', $threshold);
    app()->forgetInstance(OrderedEventRowSource::class);
    app()->forgetInstance(PartitionManager::class);
    app()->forgetInstance(SnapshotHistoryLoader::class);
    app()->forgetInstance(SnapshotCandidateStore::class);
    app()->forgetInstance(SnapshotMaterializer::class);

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
        rows: app(OrderedEventRowSource::class),
        partitions: app(PartitionManager::class),
        snapshotMaterializer: app(SnapshotMaterializer::class),
        snapshotHistoryLoader: app(SnapshotHistoryLoader::class),
        snapshotCandidates: app(SnapshotCandidateStore::class),
    );
}

function snapshotOperationsFreshId(): string
{
    return (string) Str::uuid7();
}

function seedSnapshotProbeAggregate(EventStore $store, string $aggregateType, string $namePrefix): string
{
    $aggregateId = snapshotOperationsFreshId();

    $store->append(new ProfileCreated($aggregateId, $namePrefix.'-1'), $aggregateType, $aggregateId, 0);
    $store->append(new ProfileRenamed($aggregateId, $namePrefix.'-2'), $aggregateType, $aggregateId, 1);
    $store->append(new ProfileRenamed($aggregateId, $namePrefix.'-3'), $aggregateType, $aggregateId, 2);

    return $aggregateId;
}

function appendProbeEventAt(
    EventStore $store,
    Event $event,
    string $aggregateType,
    string $aggregateId,
    ?int $expectedAggregateVersion,
    string $recordedAt,
): void {
    $timestamp = new DateTimeImmutable($recordedAt, new DateTimeZone('UTC'));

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

function findScheduledCommand(ConsoleSchedule $schedule, string $needle): Illuminate\Console\Scheduling\Event
{
    foreach ($schedule->events() as $event) {
        if (str_contains($event->command, $needle)) {
            return $event;
        }
    }

    throw new RuntimeException(sprintf('Scheduled command containing [%s] was not registered.', $needle));
}

function scheduleFromRouteFile(string $routeFile, array $config): ConsoleSchedule
{
    $schedule = new ConsoleSchedule(app());

    app()->instance(ConsoleSchedule::class, $schedule);
    config()->set('photon.versioned_state.snapshots.schedule', $config);

    require $routeFile;

    return $schedule;
}

function demoConsoleRouteFile(): string
{
    $resolved = realpath('/var/demo/laravel/routes/console.php');

    if ($resolved === false || ! is_file($resolved)) {
        throw new RuntimeException('The demo Laravel console route file is not mounted into the test container.');
    }

    return $resolved;
}

/**
 * @return list<SnapshotValidationMismatch>
 */
function snapshotValidationMismatches(string $prefix, int $count): array
{
    $mismatches = [];

    foreach (range(1, $count) as $index) {
        $mismatches[] = new SnapshotValidationMismatch(
            subjectType: 'aggregate',
            subjectId: $prefix.'-'.$index,
            snapshotHash: 'snapshot-'.$prefix.'-'.$index,
            replayHash: 'replay-'.$prefix.'-'.$index,
            details: [
                'field' => 'name',
                'before' => 'before-'.$prefix.'-'.$index,
                'after' => 'after-'.$prefix.'-'.$index,
            ],
        );
    }

    return $mismatches;
}

it('scans the full aggregate type for manual take and refreshes same-version internal events into the stored payload', function (): void {
    $store = snapshotOperationsEventStore(threshold: 100);

    $firstId = seedSnapshotProbeAggregate($store, 'snapshot_profile_probe', 'first');
    $secondId = seedSnapshotProbeAggregate($store, 'snapshot_profile_probe', 'second');

    expect(DB::table('photon_snapshot_candidates')->count())->toBe(0);

    $exit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'snapshot_profile_probe',
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['command'])->toBe('photon:snapshot:take')
        ->and($payload['aggregate_type'])->toBe('snapshot_profile_probe')
        ->and($payload['summary'])->toBe([
            'inspected' => 2,
            'created' => 2,
            'skipped' => 0,
            'failed' => 0,
        ])
        ->and($payload['failures'])->toBe([]);

    $versions = DB::table('aggregate_snapshots')
        ->where('aggregate_type', 'snapshot_profile_probe')
        ->orderBy('aggregate_id')
        ->orderBy('at_aggregate_version')
        ->get(['aggregate_id', 'at_aggregate_version'])
        ->map(fn (object $row): array => [
            'aggregate_id' => (string) $row->aggregate_id,
            'at_aggregate_version' => (int) $row->at_aggregate_version,
        ])
        ->all();

    expect($versions)->toBe([
        ['aggregate_id' => $firstId, 'at_aggregate_version' => 3],
        ['aggregate_id' => $secondId, 'at_aggregate_version' => 3],
    ]);

    $repeatExit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'snapshot_profile_probe',
        '--json' => true,
    ]);
    $repeatPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($repeatExit)->toBe(0)
        ->and($repeatPayload['summary'])->toBe([
            'inspected' => 2,
            'created' => 0,
            'skipped' => 2,
            'failed' => 0,
        ]);

    $publicationStore = snapshotOperationsEventStore(threshold: 2);
    $publicationId = snapshotOperationsFreshId();

    appendProbeEventAt($publicationStore, new PublicationCreated($publicationId, 'v1'), 'publication', $publicationId, 0, '2026-05-20 10:00:00.000000');
    appendProbeEventAt($publicationStore, new PublicationRetitled('v2'), 'publication', $publicationId, 1, '2026-05-20 10:01:00.000000');

    appendProbeEventAt($publicationStore, new PublicationHealthChecked('ok'), 'publication', $publicationId, 2, '2026-05-20 10:02:00.000000');

    $publicationExit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'publication',
        '--json' => true,
    ]);
    $publicationPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    $publicationSnapshot = app(SnapshotStore::class)->loadLatestValid('publication', $publicationId);

    expect($publicationExit)->toBe(0)
        ->and($publicationPayload['summary'])->toBe([
            'inspected' => 1,
            'created' => 1,
            'skipped' => 0,
            'failed' => 0,
        ])
        ->and($publicationSnapshot?->atAggregateVersion)->toBe(2)
        ->and($publicationSnapshot?->payload['health_check'] ?? null)->toBe('ok')
        ->and($publicationSnapshot?->coveredUntilAppendOrder)->not->toBeNull()
        ->and(DB::table('photon_snapshot_candidates')->where('aggregate_type', 'publication')->count())->toBe(0);

    $publicationRepeatExit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'publication',
        '--json' => true,
    ]);
    $publicationRepeatPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($publicationRepeatExit)->toBe(0)
        ->and($publicationRepeatPayload['summary'])->toBe([
            'inspected' => 1,
            'created' => 0,
            'skipped' => 1,
            'failed' => 0,
        ]);
});

it('supports explicit queued take batches without replacing the manual full-scan contract', function (): void {
    config()->set('photon.versioned_state.snapshots.schedule.take', [
        [
            'aggregate_type' => 'publication',
            'cadence' => 'daily',
            'mode' => 'queued',
            'limit' => 1,
        ],
    ]);

    $store = snapshotOperationsEventStore(threshold: 2);
    $firstId = snapshotOperationsFreshId();
    $secondId = snapshotOperationsFreshId();

    appendProbeEventAt($store, new PublicationCreated($firstId, 'first-v1'), 'publication', $firstId, 0, '2026-05-20 11:00:00.000000');
    appendProbeEventAt($store, new PublicationRetitled('first-v2'), 'publication', $firstId, 1, '2026-05-20 11:01:00.000000');
    appendProbeEventAt($store, new PublicationHealthChecked('ok-1'), 'publication', $firstId, 2, '2026-05-20 11:02:00.000000');

    appendProbeEventAt($store, new PublicationCreated($secondId, 'second-v1'), 'publication', $secondId, 0, '2026-05-20 11:03:00.000000');
    appendProbeEventAt($store, new PublicationRetitled('second-v2'), 'publication', $secondId, 1, '2026-05-20 11:04:00.000000');
    appendProbeEventAt($store, new PublicationHealthChecked('ok-2'), 'publication', $secondId, 2, '2026-05-20 11:05:00.000000');

    expect(DB::table('photon_snapshot_candidates')
        ->where('aggregate_type', 'publication')
        ->count())->toBe(2);

    $firstExit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'publication',
        '--queued' => true,
        '--limit' => 1,
        '--json' => true,
    ]);
    $firstPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($firstExit)->toBe(0)
        ->and($firstPayload['summary'])->toBe([
            'inspected' => 1,
            'created' => 1,
            'skipped' => 0,
            'failed' => 0,
        ])
        ->and(DB::table('photon_snapshot_candidates')
            ->where('aggregate_type', 'publication')
            ->count())->toBe(1);

    $secondExit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'publication',
        '--queued' => true,
        '--limit' => 1,
        '--json' => true,
    ]);
    $secondPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($secondExit)->toBe(0)
        ->and($secondPayload['summary'])->toBe([
            'inspected' => 1,
            'created' => 1,
            'skipped' => 0,
            'failed' => 0,
        ])
        ->and(DB::table('photon_snapshot_candidates')
            ->where('aggregate_type', 'publication')
            ->count())->toBe(0);
});

it('supports bounded manual full-scan take without switching to queued mode', function (): void {
    $store = snapshotOperationsEventStore(threshold: 100);

    seedSnapshotProbeAggregate($store, 'snapshot_profile_probe', 'first');
    seedSnapshotProbeAggregate($store, 'snapshot_profile_probe', 'second');
    seedSnapshotProbeAggregate($store, 'snapshot_profile_probe', 'third');

    $exit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'snapshot_profile_probe',
        '--limit' => 2,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['summary'])->toBe([
            'inspected' => 2,
            'created' => 2,
            'skipped' => 0,
            'failed' => 0,
        ])
        ->and(DB::table('aggregate_snapshots')
            ->where('aggregate_type', 'snapshot_profile_probe')
            ->count())->toBe(2)
        ->and(DB::table('photon_snapshot_candidates')
            ->where('aggregate_type', 'snapshot_profile_probe')
            ->count())->toBe(0);
});

it('avoids redundant snapshot-boundary joins when queued take already supplies coverage metadata', function (): void {
    config()->set('photon.versioned_state.snapshots.schedule.take', [
        [
            'aggregate_type' => 'publication',
            'cadence' => 'daily',
            'mode' => 'queued',
            'limit' => 2,
        ],
    ]);

    $store = snapshotOperationsEventStore(threshold: 2);
    $firstId = snapshotOperationsFreshId();
    $secondId = snapshotOperationsFreshId();

    appendProbeEventAt($store, new PublicationCreated($firstId, 'first-v1'), 'publication', $firstId, 0, '2026-05-20 11:10:00.000000');
    appendProbeEventAt($store, new PublicationRetitled('first-v2'), 'publication', $firstId, 1, '2026-05-20 11:11:00.000000');
    appendProbeEventAt($store, new PublicationHealthChecked('ok-1'), 'publication', $firstId, 2, '2026-05-20 11:12:00.000000');

    appendProbeEventAt($store, new PublicationCreated($secondId, 'second-v1'), 'publication', $secondId, 0, '2026-05-20 11:13:00.000000');
    appendProbeEventAt($store, new PublicationRetitled('second-v2'), 'publication', $secondId, 1, '2026-05-20 11:14:00.000000');
    appendProbeEventAt($store, new PublicationHealthChecked('ok-2'), 'publication', $secondId, 2, '2026-05-20 11:15:00.000000');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $exit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'publication',
        '--queued' => true,
        '--limit' => 2,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $queries = collect(DB::getQueryLog());
    DB::disableQueryLog();

    $boundaryQueries = $queries->filter(function (array $entry): bool {
        $query = strtolower((string) ($entry['query'] ?? ''));

        return str_contains($query, 'photon_event_write_guards as "guards"')
            && str_contains($query, 'join "photon_events" as "events"');
    });

    expect($exit)->toBe(0)
        ->and($payload['summary'])->toBe([
            'inspected' => 2,
            'created' => 2,
            'skipped' => 0,
            'failed' => 0,
        ])
        ->and($boundaryQueries)->toHaveCount(0);
});

it('avoids queued candidate existence probes when draining known snapshot candidates', function (): void {
    config()->set('photon.versioned_state.snapshots.schedule.take', [
        [
            'aggregate_type' => 'publication',
            'cadence' => 'daily',
            'mode' => 'queued',
            'limit' => 2,
        ],
    ]);

    $store = snapshotOperationsEventStore(threshold: 2);
    $firstId = snapshotOperationsFreshId();
    $secondId = snapshotOperationsFreshId();

    appendProbeEventAt($store, new PublicationCreated($firstId, 'first-v1'), 'publication', $firstId, 0, '2026-05-20 11:20:00.000000');
    appendProbeEventAt($store, new PublicationRetitled('first-v2'), 'publication', $firstId, 1, '2026-05-20 11:21:00.000000');
    appendProbeEventAt($store, new PublicationHealthChecked('ok-1'), 'publication', $firstId, 2, '2026-05-20 11:22:00.000000');

    appendProbeEventAt($store, new PublicationCreated($secondId, 'second-v1'), 'publication', $secondId, 0, '2026-05-20 11:23:00.000000');
    appendProbeEventAt($store, new PublicationRetitled('second-v2'), 'publication', $secondId, 1, '2026-05-20 11:24:00.000000');
    appendProbeEventAt($store, new PublicationHealthChecked('ok-2'), 'publication', $secondId, 2, '2026-05-20 11:25:00.000000');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $exit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'publication',
        '--queued' => true,
        '--limit' => 2,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $queries = collect(DB::getQueryLog());
    DB::disableQueryLog();

    $candidateQueries = $queries->filter(function (array $entry): bool {
        $query = strtolower((string) ($entry['query'] ?? ''));

        return str_contains($query, 'photon_snapshot_candidates');
    });
    $candidateExistenceQueries = $candidateQueries->filter(fn (array $entry): bool => str_contains(strtolower((string) ($entry['query'] ?? '')), 'exists'));
    $candidateDeleteQueries = $candidateQueries->filter(fn (array $entry): bool => str_starts_with(strtolower((string) ($entry['query'] ?? '')), 'delete'));

    expect($exit)->toBe(0)
        ->and($payload['summary'])->toBe([
            'inspected' => 2,
            'created' => 2,
            'skipped' => 0,
            'failed' => 0,
        ])
        ->and($candidateExistenceQueries)->toHaveCount(0)
        ->and($candidateDeleteQueries)->toHaveCount(2);
});

it('fails manual snapshot take for unknown and unsupported aggregate types', function (): void {
    $store = snapshotOperationsEventStore(threshold: 100);
    seedSnapshotProbeAggregate($store, 'snapshot_profile_unsupported', 'unsupported');

    $unknownExit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'snapshot_profile_missing',
        '--json' => true,
    ]);
    $unknownPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($unknownExit)->toBe(1)
        ->and($unknownPayload['failures'][0]['message'])->toBe('Unknown aggregate type.');

    $unsupportedExit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'snapshot_profile_unsupported',
        '--json' => true,
    ]);
    $unsupportedPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($unsupportedExit)->toBe(1)
        ->and($unsupportedPayload['failures'][0]['message'])->toBe('Aggregate type does not implement SnapshotCapable.');
});

it('redacts snapshot materialization exceptions in both json and human take output', function (): void {
    Log::spy();
    $store = snapshotOperationsEventStore(threshold: 100);
    $aggregateId = seedSnapshotProbeAggregate($store, 'sec_leak', 'secret');

    app(SnapshotStore::class)->save(
        'sec_leak',
        $aggregateId,
        atAggregateVersion: 1,
        payload: ['name' => 'stale-secret'],
        schemaVersion: 1,
    );

    $jsonExit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'sec_leak',
        '--json' => true,
    ]);
    $jsonOutput = Artisan::output();
    $jsonPayload = json_decode($jsonOutput, true, flags: JSON_THROW_ON_ERROR);

    expect($jsonExit)->toBe(1)
        ->and($jsonPayload['summary'])->toBe([
            'inspected' => 1,
            'created' => 0,
            'skipped' => 0,
            'failed' => 1,
        ])
        ->and($jsonPayload['failures'])->toBe([
            [
                'aggregate_id' => $aggregateId,
                'code' => 'snapshot_materialization_failed',
                'message' => 'Snapshot materialization failed.',
            ],
        ])
        ->and($jsonOutput)->not->toContain('supersecret');

    $humanExit = Artisan::call('photon:snapshot:take', [
        'aggregateType' => 'sec_leak',
    ]);
    $humanOutput = Artisan::output();

    expect($humanExit)->toBe(1)
        ->and($humanOutput)->toContain('Snapshot take finished for [sec_leak]')
        ->and($humanOutput)->toContain('failed=1')
        ->and($humanOutput)->not->toContain('supersecret');

    Log::shouldHaveReceived('warning')->twice()->withArgs(
        static fn (string $message, array $context): bool => $message === 'Photon snapshot operation failed.'
            && ($context['code'] ?? null) === 'snapshot_materialization_failed'
            && ($context['command'] ?? null) === 'photon:snapshot:take'
            && ($context['aggregate_type'] ?? null) === 'sec_leak'
            && ($context['aggregate_id'] ?? null) === $aggregateId
            && ($context['exception_class'] ?? null) === RuntimeException::class
            && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'supersecret'),
    );
});

it('prunes only expired invalidated snapshots and preserves current valid rows', function (): void {
    $aggregateId = snapshotOperationsFreshId();
    $expiredRows = [];

    foreach (range(1, 125) as $version) {
        $expiredRows[] = [
            'aggregate_type' => 'snapshot_profile_probe',
            'aggregate_id' => $aggregateId,
            'at_aggregate_version' => $version,
            'payload' => json_encode(['name' => 'old-invalid-'.$version], JSON_THROW_ON_ERROR),
            'schema_version' => 1,
            'created_at' => '2026-05-01 00:00:00.000000',
            'covered_until_append_order' => $version,
            'covered_until_recorded_at' => '2026-05-01 00:00:00.000000',
            'invalidated_at' => '2026-05-01 00:00:00.000000',
        ];
    }

    DB::table('aggregate_snapshots')->insert([
        ...$expiredRows,
        [
            'aggregate_type' => 'snapshot_profile_probe',
            'aggregate_id' => $aggregateId,
            'at_aggregate_version' => 126,
            'payload' => json_encode(['name' => 'recent-invalid'], JSON_THROW_ON_ERROR),
            'schema_version' => 1,
            'created_at' => '2026-05-19 00:00:00.000000',
            'covered_until_append_order' => 126,
            'covered_until_recorded_at' => '2026-05-19 00:00:00.000000',
            'invalidated_at' => '2026-05-19 00:00:00.000000',
        ],
        [
            'aggregate_type' => 'snapshot_profile_probe',
            'aggregate_id' => $aggregateId,
            'at_aggregate_version' => 127,
            'payload' => json_encode(['name' => 'current-valid'], JSON_THROW_ON_ERROR),
            'schema_version' => 1,
            'created_at' => '2026-05-20 00:00:00.000000',
            'covered_until_append_order' => 127,
            'covered_until_recorded_at' => '2026-05-20 00:00:00.000000',
            'invalidated_at' => null,
        ],
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $exit = Artisan::call('photon:snapshot:prune', [
        '--keep' => 10,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $queries = collect(DB::getQueryLog());
    DB::disableQueryLog();

    $deleteQueries = $queries->filter(fn (array $entry): bool => str_starts_with(strtolower((string) ($entry['query'] ?? '')), 'delete'));
    $pruneIndex = DB::connection()->getDriverName() === 'pgsql'
        ? DB::table('pg_indexes')->where('indexname', 'aggregate_snapshots_invalidated_prune_idx')->exists()
        : true;

    expect($exit)->toBe(0)
        ->and($payload)->toBe([
            'command' => 'photon:snapshot:prune',
            'keep_days' => 10,
            'summary' => ['deleted' => 125],
            'errors' => [],
        ])
        ->and(DB::table('aggregate_snapshots')
            ->where('aggregate_type', 'snapshot_profile_probe')
            ->where('aggregate_id', $aggregateId)
            ->orderBy('at_aggregate_version')
            ->pluck('at_aggregate_version')
            ->map(fn (mixed $version): int => (int) $version)
            ->all())->toBe([126, 127])
        ->and(app(SnapshotStore::class)->loadLatestValid('snapshot_profile_probe', $aggregateId)?->atAggregateVersion)->toBe(127)
        ->and($deleteQueries->count())->toBeGreaterThan(1)
        ->and($pruneIndex)->toBeTrue();
});

it('redacts snapshot prune execution failures in both json and human output', function (): void {
    Log::spy();
    $connection = Mockery::mock(ConnectionInterface::class);
    $connection->shouldReceive('getName')->andReturn('db-password=supersecret');

    app()->instance(SnapshotStore::class, new SnapshotStore($connection));

    $jsonExit = Artisan::call('photon:snapshot:prune', [
        '--keep' => 30,
        '--json' => true,
    ]);
    $jsonOutput = Artisan::output();
    $jsonPayload = json_decode($jsonOutput, true, flags: JSON_THROW_ON_ERROR);

    expect($jsonExit)->toBe(1)
        ->and($jsonPayload)->toBe([
            'command' => 'photon:snapshot:prune',
            'keep_days' => 30,
            'summary' => ['deleted' => 0],
            'errors' => [[
                'code' => 'snapshot_prune_failed',
                'message' => 'Snapshot prune failed.',
            ]],
        ])
        ->and($jsonOutput)->not->toContain('supersecret');

    $humanExit = Artisan::call('photon:snapshot:prune', [
        '--keep' => 30,
    ]);
    $humanOutput = Artisan::output();

    expect($humanExit)->toBe(1)
        ->and($humanOutput)->toContain('Snapshot prune failed.')
        ->and($humanOutput)->not->toContain('supersecret');

    Log::shouldHaveReceived('warning')->twice()->withArgs(
        static fn (string $message, array $context): bool => $message === 'Photon snapshot operation failed.'
            && ($context['code'] ?? null) === 'snapshot_prune_failed'
            && ($context['command'] ?? null) === 'photon:snapshot:prune'
            && ($context['keep_days'] ?? null) === 30
            && is_string($context['exception_class'] ?? null)
            && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'supersecret'),
    );
});

it('returns structured validation success and persists only fixed safe mismatch metadata', function (): void {
    app(RebuildRegistry::class)->register(new SnapshotOperationsProbeDefinition('snapshot-validate-clean'));

    $successExit = Artisan::call('photon:replay:validate-snapshots', [
        '--type' => ['snapshot-validate-clean'],
        '--limit' => 5,
        '--json' => true,
    ]);
    $successPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($successExit)->toBe(0)
        ->and($successPayload['command'])->toBe('photon:replay:validate-snapshots')
        ->and($successPayload['limit'])->toBe(5)
        ->and($successPayload['summary'])->toBe([
            'checked' => 1,
            'invalid' => 0,
        ])
        ->and($successPayload['violations'])->toBe([]);

    app(RebuildRegistry::class)->register(new SnapshotOperationsProbeDefinition(
        'snapshot-validate-dirty',
        [
            new SnapshotValidationMismatch(
                subjectType: 'aggregate',
                subjectId: 'probe-1',
                snapshotHash: 'aaa',
                replayHash: 'bbb',
                details: [
                    'field' => 'name',
                    'before' => 'Alice',
                    'after' => 'Bob',
                    'nested' => ['token' => 'secret-token'],
                    'secret-token-123' => 'value',
                ],
            ),
        ],
    ));

    $failureExit = Artisan::call('photon:replay:validate-snapshots', [
        '--type' => ['snapshot-validate-dirty'],
        '--limit' => 5,
        '--json' => true,
    ]);
    $failurePayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($failureExit)->toBe(1)
        ->and($failurePayload['summary'])->toBe([
            'checked' => 1,
            'invalid' => 1,
        ])
        ->and($failurePayload['violations'][0])->toMatchArray([
            'projection_type' => 'snapshot-validate-dirty',
            'subject_type' => 'aggregate',
            'subject_id' => 'probe-1',
            'snapshot_hash' => 'aaa',
            'replay_hash' => 'bbb',
            'details' => [
                'redacted' => true,
                'entry_count' => 5,
            ],
        ])
        ->and(DB::table(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)
            ->where('projection_type', 'snapshot-validate-dirty')
            ->value('subject_id'))->toBe('probe-1')
        ->and((string) DB::table(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)
            ->where('projection_type', 'snapshot-validate-dirty')
            ->value('details'))->not->toContain('Alice')
        ->and((string) DB::table(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)
            ->where('projection_type', 'snapshot-validate-dirty')
            ->value('details'))->not->toContain('secret-token-123')
        ->and((string) DB::table(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)
            ->where('projection_type', 'snapshot-validate-dirty')
            ->value('details'))->not->toContain('secret-token');
});

it('rejects unknown requested validation projection types', function (): void {
    app(RebuildRegistry::class)->register(new SnapshotOperationsProbeDefinition('snapshot-validate-known'));

    $exit = Artisan::call('photon:replay:validate-snapshots', [
        '--type' => ['snapshot-validate-known', 'definitely-missing'],
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(1)
        ->and($payload)->toBe([
            'command' => 'photon:replay:validate-snapshots',
            'limit' => 100,
            'summary' => [
                'checked' => 0,
                'invalid' => 0,
            ],
            'violations' => [],
            'definitions' => [],
            'errors' => [[
                'code' => 'unknown_projection_type',
                'message' => 'One or more requested projection types are not registered.',
                'types' => ['definitely-missing'],
            ]],
        ]);
});

it('rejects non-positive validation limits instead of coercing them', function (): void {
    app(RebuildRegistry::class)->register(new SnapshotOperationsProbeDefinition('snapshot-validate-known'));

    $zeroExit = Artisan::call('photon:replay:validate-snapshots', [
        '--limit' => 0,
        '--json' => true,
    ]);
    $zeroPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($zeroExit)->toBe(1)
        ->and($zeroPayload)->toBe([
            'command' => 'photon:replay:validate-snapshots',
            'limit' => 0,
            'summary' => [
                'checked' => 0,
                'invalid' => 0,
            ],
            'violations' => [],
            'definitions' => [],
            'errors' => [[
                'code' => 'invalid_limit',
                'message' => 'The --limit option must be a positive integer.',
            ]],
        ]);

    $negativeExit = Artisan::call('photon:replay:validate-snapshots', [
        '--limit' => -5,
        '--json' => true,
    ]);
    $negativePayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($negativeExit)->toBe(1)
        ->and($negativePayload)->toBe([
            'command' => 'photon:replay:validate-snapshots',
            'limit' => -5,
            'summary' => [
                'checked' => 0,
                'invalid' => 0,
            ],
            'violations' => [],
            'definitions' => [],
            'errors' => [[
                'code' => 'invalid_limit',
                'message' => 'The --limit option must be a positive integer.',
            ]],
        ]);
});

it('returns structured json failures when snapshot validation execution raises an operational error', function (): void {
    Log::spy();
    app(RebuildRegistry::class)->register(new ExplodingSnapshotOperationsProbeDefinition(
        'snapshot-validate-explodes',
        'db password=supersecret',
    ));

    $exit = Artisan::call('photon:replay:validate-snapshots', [
        '--type' => ['snapshot-validate-explodes'],
        '--limit' => 5,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(1)
        ->and($payload)->toMatchArray([
            'command' => 'photon:replay:validate-snapshots',
            'limit' => 5,
            'summary' => [
                'checked' => 1,
                'invalid' => 0,
            ],
            'violations' => [],
            'errors' => [
                [
                    'projection_type' => 'snapshot-validate-explodes',
                    'code' => 'snapshot_validation_failed',
                    'message' => 'Snapshot validation failed.',
                ],
            ],
        ])
        ->and(Artisan::output())->not->toContain('supersecret');

    Log::shouldHaveReceived('warning')->once()->withArgs(
        static fn (string $message, array $context): bool => $message === 'Photon snapshot operation failed.'
            && ($context['code'] ?? null) === 'snapshot_validation_failed'
            && ($context['command'] ?? null) === 'photon:replay:validate-snapshots'
            && ($context['projection_type'] ?? null) === 'snapshot-validate-explodes'
            && ($context['exception_class'] ?? null) === RuntimeException::class
            && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'supersecret'),
    );
});

it('continues validating later definitions when an earlier snapshot validation definition fails', function (): void {
    app(RebuildRegistry::class)->register(new ExplodingSnapshotOperationsProbeDefinition(
        'snapshot-validate-continue-fail',
        'token=supersecret',
    ));
    app(RebuildRegistry::class)->register(new SnapshotOperationsProbeDefinition(
        'snapshot-validate-continue-ok',
        [
            new SnapshotValidationMismatch(
                subjectType: 'aggregate',
                subjectId: 'continue-ok',
                snapshotHash: 'snapshot-ok',
                replayHash: 'replay-ok',
                details: [
                    'field' => 'name',
                    'before' => 'Before',
                    'after' => 'After',
                ],
            ),
        ],
    ));

    $exit = Artisan::call('photon:replay:validate-snapshots', [
        '--type' => ['snapshot-validate-continue-fail', 'snapshot-validate-continue-ok'],
        '--limit' => 5,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(1)
        ->and($payload['summary'])->toBe([
            'checked' => 2,
            'invalid' => 1,
        ])
        ->and($payload['definitions'])->toContain([
            'type' => 'snapshot-validate-continue-ok',
            'invalid' => 1,
        ])
        ->and($payload['violations'])->toContain([
            'projection_type' => 'snapshot-validate-continue-ok',
            'subject_type' => 'aggregate',
            'subject_id' => 'continue-ok',
            'snapshot_hash' => 'snapshot-ok',
            'replay_hash' => 'replay-ok',
            'details' => [
                'redacted' => true,
                'entry_count' => 3,
            ],
        ])
        ->and($payload['errors'])->toContain([
            'projection_type' => 'snapshot-validate-continue-fail',
            'code' => 'snapshot_validation_failed',
            'message' => 'Snapshot validation failed.',
        ])
        ->and(DB::table(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)
            ->where('projection_type', 'snapshot-validate-continue-ok')
            ->pluck('subject_id')
            ->all())->toBe(['continue-ok'])
        ->and(Artisan::output())->not->toContain('supersecret');
});

it('preserves prior mismatch evidence when validation persistence fails for a projection refresh', function (): void {
    DB::table(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)->insert([
        'id' => (string) Str::uuid7(),
        'projection_type' => 'snapshot-validate-write-fail',
        'subject_type' => 'aggregate',
        'subject_id' => 'existing-probe',
        'snapshot_hash' => 'existing-snapshot',
        'replay_hash' => 'existing-replay',
        'details' => json_encode(['redacted' => true, 'entry_count' => 1], JSON_THROW_ON_ERROR),
        'checked_at' => '2026-05-20 00:00:00.000000',
    ]);

    app(RebuildRegistry::class)->register(new SnapshotOperationsProbeDefinition(
        'snapshot-validate-write-fail',
        [
            new SnapshotValidationMismatch(
                subjectType: 'aggregate',
                subjectId: str_repeat('x', 300),
                snapshotHash: 'new-snapshot',
                replayHash: 'new-replay',
                details: ['field' => 'name', 'before' => 'before', 'after' => 'after'],
            ),
        ],
    ));

    $exit = Artisan::call('photon:replay:validate-snapshots', [
        '--type' => ['snapshot-validate-write-fail'],
        '--limit' => 5,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(1)
        ->and($payload['errors'])->toBe([
            [
                'projection_type' => 'snapshot-validate-write-fail',
                'code' => 'snapshot_validation_failed',
                'message' => 'Snapshot validation failed.',
            ],
        ])
        ->and(DB::table(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)
            ->where('projection_type', 'snapshot-validate-write-fail')
            ->pluck('subject_id')
            ->all())->toBe(['existing-probe']);
});

it('bulk inserts validation mismatches once per definition instead of once per mismatch', function (): void {
    app(RebuildRegistry::class)->register(new SnapshotOperationsProbeDefinition(
        'snapshot-validate-bulk-a',
        snapshotValidationMismatches('bulk-a', 3),
    ));
    app(RebuildRegistry::class)->register(new SnapshotOperationsProbeDefinition(
        'snapshot-validate-bulk-b',
        snapshotValidationMismatches('bulk-b', 3),
    ));

    DB::flushQueryLog();
    DB::enableQueryLog();
    $exit = Artisan::call('photon:replay:validate-snapshots', [
        '--type' => ['snapshot-validate-bulk-a', 'snapshot-validate-bulk-b'],
        '--limit' => 10,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $queries = collect(DB::getQueryLog());
    DB::disableQueryLog();

    $insertQueries = $queries->filter(function (array $entry): bool {
        $query = strtolower((string) ($entry['query'] ?? ''));

        return str_contains($query, OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)
            && str_starts_with($query, 'insert');
    });
    $deleteQueries = $queries->filter(function (array $entry): bool {
        $query = strtolower((string) ($entry['query'] ?? ''));

        return str_contains($query, OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)
            && str_starts_with($query, 'delete');
    });

    expect($exit)->toBe(1)
        ->and($payload['summary'])->toBe([
            'checked' => 2,
            'invalid' => 6,
        ])
        ->and($insertQueries)->toHaveCount(2)
        ->and($deleteQueries)->toHaveCount(2)
        ->and(DB::table(OperationalGuards::SNAPSHOT_MISMATCHES_TABLE)
            ->whereIn('projection_type', ['snapshot-validate-bulk-a', 'snapshot-validate-bulk-b'])
            ->count())->toBe(6);
});

it('boots take prune and validate schedules through the actual route-level console composition paths', function (): void {
    $defaultSchedule = app(ConsoleSchedule::class);
    $defaultPrune = findScheduledCommand($defaultSchedule, 'photon:snapshot:prune');
    $defaultValidate = findScheduledCommand($defaultSchedule, 'photon:replay:validate-snapshots');

    expect($defaultPrune->command)->toContain('--keep=30')
        ->and($defaultPrune->expression)->toBe('0 0 * * *')
        ->and($defaultPrune->withoutOverlapping)->toBeTrue()
        ->and($defaultValidate->command)->toContain('--limit=100')
        ->and($defaultValidate->expression)->toBe('0 * * * *')
        ->and($defaultValidate->withoutOverlapping)->toBeTrue();

    $testsSchedule = scheduleFromRouteFile(base_path('routes/console.php'), [
        'take' => [
            ['aggregate_type' => 'snapshot_profile_probe', 'cadence' => 'daily', 'mode' => 'queued', 'limit' => 25],
        ],
        'prune' => ['keep_days' => 30, 'cadence' => 'daily'],
        'validate' => ['limit' => 25, 'cadence' => 'hourly'],
    ]);
    $demoRouteFile = demoConsoleRouteFile();
    $demoSchedule = scheduleFromRouteFile($demoRouteFile, [
        'take' => [
            ['aggregate_type' => 'snapshot_profile_probe', 'cadence' => 'daily', 'mode' => 'queued', 'limit' => 25],
        ],
        'prune' => ['keep_days' => 30, 'cadence' => 'daily'],
        'validate' => ['limit' => 25, 'cadence' => 'hourly'],
    ]);
    $defaultQueuedModeSchedule = scheduleFromRouteFile(base_path('routes/console.php'), [
        'take' => [
            ['aggregate_type' => 'snapshot_profile_probe', 'cadence' => 'daily'],
        ],
        'prune' => ['keep_days' => 30, 'cadence' => 'daily'],
        'validate' => ['limit' => 25, 'cadence' => 'hourly'],
    ]);
    $fullModeSchedule = scheduleFromRouteFile(base_path('routes/console.php'), [
        'take' => [
            ['aggregate_type' => 'snapshot_profile_probe', 'cadence' => 'daily', 'mode' => 'full', 'limit' => 2],
        ],
        'prune' => ['keep_days' => 30, 'cadence' => 'daily'],
        'validate' => ['limit' => 25, 'cadence' => 'hourly'],
    ]);

    foreach ([$testsSchedule, $demoSchedule] as $schedule) {
        $take = findScheduledCommand($schedule, 'photon:snapshot:take');
        $prune = findScheduledCommand($schedule, 'photon:snapshot:prune');
        $validate = findScheduledCommand($schedule, 'photon:replay:validate-snapshots');

        expect($take->command)->toContain('snapshot_profile_probe')
            ->toContain('--queued')
            ->toContain('--limit=25')
            ->and($take->expression)->toBe('0 0 * * *')
            ->and($take->withoutOverlapping)->toBeTrue()
            ->and($prune->command)->toContain('--keep=30')
            ->and($prune->expression)->toBe('0 0 * * *')
            ->and($prune->withoutOverlapping)->toBeTrue()
            ->and($validate->command)->toContain('--limit=25')
            ->and($validate->expression)->toBe('0 * * * *')
            ->and($validate->withoutOverlapping)->toBeTrue();
    }

    $defaultQueuedTake = findScheduledCommand($defaultQueuedModeSchedule, 'photon:snapshot:take');
    $fullModeTake = findScheduledCommand($fullModeSchedule, 'photon:snapshot:take');

    expect($defaultQueuedTake->command)->toContain('snapshot_profile_probe')
        ->toContain('--queued')
        ->toContain('--limit=100')
        ->and(realpath(base_path('routes/console.php')))->not->toBe($demoRouteFile);

    expect($fullModeTake->command)->toContain('snapshot_profile_probe')
        ->toContain('--limit=2')
        ->not->toContain('--queued');

    $registrar = app(SnapshotScheduleRegistrar::class);

    expect(fn () => $registrar->register(new ConsoleSchedule(app()), [
        'take' => [
            ['aggregate_type' => 'snapshot_profile_probe', 'cadence' => 'fortnightly'],
        ],
    ]))->toThrow(InvalidArgumentException::class, 'Unsupported cadence [fortnightly]');

    expect(fn () => $registrar->register(new ConsoleSchedule(app()), [
        'take' => [
            ['aggregate_type' => 'snapshot_profile_probe', 'cadence' => 'daily', 'mode' => 'full'],
        ],
    ]))->toThrow(InvalidArgumentException::class, 'limit must be provided for explicit full-mode schedules');
});

it('avoids candidate-table write churn on threshold snapshots and only queues later uncovered updates', function (): void {
    config()->set('photon.versioned_state.snapshots.schedule.take', [
        [
            'aggregate_type' => 'publication',
            'cadence' => 'daily',
        ],
    ]);

    $store = snapshotOperationsEventStore(threshold: 2);
    $aggregateId = snapshotOperationsFreshId();

    appendProbeEventAt($store, new PublicationCreated($aggregateId, 'v1'), 'publication', $aggregateId, 0, '2026-05-20 12:00:00.000000');

    DB::flushQueryLog();
    DB::enableQueryLog();
    appendProbeEventAt($store, new PublicationRetitled('v2'), 'publication', $aggregateId, 1, '2026-05-20 12:01:00.000000');
    $thresholdQueries = collect(DB::getQueryLog());
    $queuedAfterThreshold = DB::table('photon_snapshot_candidates')
        ->where('aggregate_type', 'publication')
        ->where('aggregate_id', $aggregateId)
        ->count();

    DB::flushQueryLog();
    appendProbeEventAt($store, new PublicationHealthChecked('ok'), 'publication', $aggregateId, 2, '2026-05-20 12:02:00.000000');
    DB::disableQueryLog();

    $candidateWritesAtThreshold = $thresholdQueries->filter(function (array $entry): bool {
        $query = strtolower(trim((string) ($entry['query'] ?? '')));

        return str_contains($query, 'photon_snapshot_candidates')
            && preg_match('/^(insert|update|delete)/', $query) === 1;
    });

    expect($candidateWritesAtThreshold)->toHaveCount(0)
        ->and($queuedAfterThreshold)->toBe(0)
        ->and(DB::table('photon_snapshot_candidates')
            ->where('aggregate_type', 'publication')
            ->where('aggregate_id', $aggregateId)
            ->count())->toBe(1);
});

it('keeps the recurring auto-snapshot rail at threshold 100 across versions 100 200 and 300', function (): void {
    $store = snapshotOperationsEventStore(threshold: 100);
    $aggregateId = snapshotOperationsFreshId();

    $store->append(new ProfileCreated($aggregateId, 'v1'), 'snapshot_profile_probe', $aggregateId, 0);

    foreach (range(2, 300) as $version) {
        $store->append(
            new ProfileRenamed($aggregateId, 'v'.$version),
            'snapshot_profile_probe',
            $aggregateId,
            $version - 1,
        );
    }

    expect(DB::table('aggregate_snapshots')
        ->where('aggregate_type', 'snapshot_profile_probe')
        ->where('aggregate_id', $aggregateId)
        ->orderBy('at_aggregate_version')
        ->pluck('at_aggregate_version')
        ->map(fn (mixed $version): int => (int) $version)
        ->all())->toBe([100, 200, 300]);
});
