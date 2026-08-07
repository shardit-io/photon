<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorDispatchContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\ReleasePreviewDefinition;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistration;
use Init\Photon\VersionedState\Releases\DraftAwareProjectionRegistry;
use Init\Photon\VersionedState\Releases\Events\ReleaseCancelled;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Releases\ReleaseContentsProjection;
use Init\Photon\VersionedState\Releases\ReleasePreviewDriver;
use Init\Photon\VersionedState\Releases\UnsupportedReleaseProjectionException;

final class ReleaseProjectionProbeCreated extends Event
{
    public function __construct(
        public readonly string $probeId,
        public readonly string $name,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class ReleaseProjectionProbeRenamed extends Event
{
    public function __construct(
        public readonly string $probeId,
        public readonly string $name,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class UnregisteredReleaseProjectionProbeCreated extends Event
{
    public function __construct(
        public readonly string $probeId,
        public readonly string $name,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class ReleaseProjectionProbeProjector extends Projector
{
    protected function applyReleaseProjectionProbeCreated(ReleaseProjectionProbeCreated $event): void
    {
        DB::table('release_projection_probe_live')->updateOrInsert(
            ['probe_id' => $event->probeId],
            ['name' => $event->name],
        );
    }

    protected function applyReleaseProjectionProbeRenamed(ReleaseProjectionProbeRenamed $event): void
    {
        DB::table('release_projection_probe_live')
            ->where('probe_id', $event->probeId)
            ->update(['name' => $event->name]);
    }
}

final class ReleaseProjectionProbePreviewDriver implements ReleasePreviewDriver
{
    public function apply(Event $event, ProjectorDispatchContext $context): void
    {
        $name = match (true) {
            $event instanceof ReleaseProjectionProbeCreated => $event->name,
            $event instanceof ReleaseProjectionProbeRenamed => $event->name,
            default => throw new LogicException('Unexpected probe event for release preview test.'),
        };

        $existingVersion = DB::table('release_projection_probe_preview')
            ->where('release_id', $context->releaseId)
            ->where('probe_id', $context->aggregateId)
            ->value('release_version');

        DB::table('release_projection_probe_preview')->updateOrInsert(
            [
                'release_id' => $context->releaseId,
                'probe_id' => $context->aggregateId,
            ],
            [
                'name' => $name,
                'release_version' => ($existingVersion === null ? 0 : (int) $existingVersion) + 1,
                'live_aggregate_version' => $context->aggregateVersion,
            ],
        );

        DB::table('release_contents')->updateOrInsert(
            [
                'release_id' => $context->releaseId,
                'aggregate_type' => $context->aggregateType,
                'aggregate_id' => $context->aggregateId,
            ],
            [
                'summary' => json_encode(['name' => $name], JSON_THROW_ON_ERROR),
                'created_at' => $context->recordedAt->format('Y-m-d H:i:s.u'),
                'updated_at' => $context->recordedAt->format('Y-m-d H:i:s.u'),
            ],
        );
    }

    public function cleanup(string $releaseId, string $aggregateId): void
    {
        DB::table('release_projection_probe_preview')
            ->where('release_id', $releaseId)
            ->where('probe_id', $aggregateId)
            ->delete();
    }
}

beforeEach(function (): void {
    if (! Schema::hasTable('release_projection_probe_live')) {
        Schema::create('release_projection_probe_live', function (Blueprint $table): void {
            $table->uuid('probe_id')->primary();
            $table->string('name');
        });
    }

    if (! Schema::hasTable('release_projection_probe_preview')) {
        Schema::create('release_projection_probe_preview', function (Blueprint $table): void {
            $table->uuid('release_id');
            $table->uuid('probe_id');
            $table->string('name');
            $table->unsignedInteger('release_version');
            $table->unsignedInteger('live_aggregate_version');
            $table->primary(['release_id', 'probe_id']);
        });
    }

    $types = app(EventTypeRegistry::class);
    $types->register(ReleaseProjectionProbeCreated::class);
    $types->register(ReleaseProjectionProbeRenamed::class);
    $types->register(UnregisteredReleaseProjectionProbeCreated::class);

    app(ProjectorRegistry::class)->register(new ReleaseProjectionProbeProjector);
    app(DraftAwareProjectionRegistry::class)->register(new DraftAwareProjectionRegistration(
        aggregateType: 'release_probe',
        projectionClass: ReleaseContentsProjection::class,
        table: 'release_projection_probe_live',
        releasePreview: new ReleasePreviewDefinition(
            aggregateType: 'release_probe',
            payloadColumn: 'release_payload',
            aggregateVersionColumn: 'release_aggregate_version',
            driverClass: ReleaseProjectionProbePreviewDriver::class,
        ),
    ));
});

it('round-trips the release migrations with working down paths', function (): void {
    expect(Schema::hasTable('releases'))->toBeTrue()
        ->and(Schema::hasTable('release_dependencies'))->toBeTrue()
        ->and(Schema::hasTable('release_contents'))->toBeTrue()
        ->and(Schema::hasTable('release_aggregate_versions'))->toBeTrue()
        ->and(Schema::hasColumn('releases', 'scheduled_for'))->toBeTrue()
        ->and(Schema::hasColumn('release_dependencies', 'depends_on_release_id'))->toBeTrue()
        ->and(Schema::hasColumn('release_aggregate_versions', 'version'))->toBeTrue();

    Artisan::call('migrate:rollback', [
        '--path' => realpath(__DIR__.'/../../../../database/migrations'),
        '--realpath' => true,
        '--force' => true,
    ]);

    expect(Schema::hasTable('releases'))->toBeFalse()
        ->and(Schema::hasTable('release_dependencies'))->toBeFalse()
        ->and(Schema::hasTable('release_contents'))->toBeFalse()
        ->and(Schema::hasTable('release_aggregate_versions'))->toBeFalse();

    Artisan::call('migrate:fresh', ['--force' => true]);

    expect(Schema::hasTable('releases'))->toBeTrue()
        ->and(Schema::hasTable('release_dependencies'))->toBeTrue()
        ->and(Schema::hasTable('release_contents'))->toBeTrue()
        ->and(Schema::hasTable('release_aggregate_versions'))->toBeTrue();
});

it('adds the release-scoped publication history index for release editor lookups', function (): void {
    expect(photonEventIndexNames())->toContain('photon_events_publication_release_history_idx');
});

it('stores staged aggregate versions in the dedicated release table and deletes them by release id', function (): void {
    $store = app(ReleaseAggregateVersionStore::class);
    $releaseId = (string) Str::uuid7();
    $otherReleaseId = (string) Str::uuid7();
    $aggregateId = (string) Str::uuid7();

    app(EventStore::class)->append(
        Release::create('Version store release'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );
    app(EventStore::class)->append(
        Release::create('Other version store release'),
        Release::TYPE,
        $otherReleaseId,
        expectedAggregateVersion: 0,
    );

    $initialVersion = DB::transaction(
        fn (): int => $store->lockAndReadVersion($releaseId, 'release_probe', $aggregateId),
    );

    $store->upsertVersion($releaseId, 'release_probe', $aggregateId, 2);
    $store->upsertVersion($otherReleaseId, 'release_probe', $aggregateId, 5);

    $storedVersion = DB::transaction(
        fn (): int => $store->lockAndReadVersion($releaseId, 'release_probe', $aggregateId),
    );

    $store->deleteRelease($releaseId);

    expect($initialVersion)->toBe(0)
        ->and($storedVersion)->toBe(2)
        ->and(DB::table(ReleaseAggregateVersionStore::TABLE)->where('release_id', $releaseId)->count())->toBe(0)
        ->and(DB::table(ReleaseAggregateVersionStore::TABLE)->where('release_id', $otherReleaseId)->value('version'))->toBe(5);
});

it('holds the staged release-version lock until the surrounding transaction ends', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Concurrent staged-version lock assertion is postgres-specific.');
    }

    $store = app(ReleaseAggregateVersionStore::class);
    $releaseId = (string) Str::uuid7();
    $aggregateId = (string) Str::uuid7();
    $lockKey = implode(':', [$releaseId, 'release_probe', $aggregateId]);

    app(EventStore::class)->append(
        Release::create('Locking release'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );

    $secondaryConnection = 'release_version_lock_probe';
    $baseConfig = config('database.connections.'.config('database.default'));
    config()->set('database.connections.'.$secondaryConnection, $baseConfig);
    DB::purge($secondaryConnection);

    $locker = DB::connection($secondaryConnection);
    $locker->beginTransaction();

    try {
        $lockerStore = new ReleaseAggregateVersionStore($locker);
        $lockerStore->lockAndReadVersion($releaseId, 'release_probe', $aggregateId);
        $lockerStore->upsertVersion($releaseId, 'release_probe', $aggregateId, 1);

        $probeConnection = 'release_version_lock_probe_try';
        config()->set('database.connections.'.$probeConnection, $baseConfig);
        DB::purge($probeConnection);

        $probe = DB::connection($probeConnection);
        $probe->beginTransaction();

        try {
            $probeRow = $probe->selectOne(
                'SELECT pg_try_advisory_xact_lock(hashtext(?)) AS locked',
                [$lockKey],
            );

            expect((bool) ($probeRow?->locked ?? false))->toBeFalse();
        } finally {
            if ($probe->transactionLevel() > 0) {
                $probe->rollBack();
            }

            DB::disconnect($probeConnection);
            config()->offsetUnset('database.connections.'.$probeConnection);
        }
    } finally {
        if ($locker->transactionLevel() > 0) {
            $locker->rollBack();
        }

        DB::disconnect($secondaryConnection);
        config()->offsetUnset('database.connections.'.$secondaryConnection);
    }

    DB::transaction(function () use ($lockKey): void {
        $row = DB::selectOne(
            'SELECT pg_try_advisory_xact_lock(hashtext(?)) AS locked',
            [$lockKey],
        );

        expect((bool) ($row?->locked ?? false))->toBeTrue();
    });
});

/**
 * @return list<string>
 */
function photonEventIndexNames(): array
{
    return match (DB::connection()->getDriverName()) {
        'pgsql' => array_map(
            static fn (object $row): string => (string) $row->indexname,
            DB::select(
                "SELECT indexname FROM pg_indexes WHERE schemaname = current_schema() AND tablename = 'photon_events'",
            ),
        ),
        'sqlite' => array_map(
            static fn (object $row): string => (string) $row->name,
            DB::select("PRAGMA index_list('photon_events')"),
        ),
        default => array_map(
            static fn (object $row): string => (string) ($row->Key_name ?? ''),
            DB::select('SHOW INDEX FROM photon_events'),
        ),
    };
}

it('stores release preview metadata inside the draft-aware registration contract', function (): void {
    $registry = new DraftAwareProjectionRegistry;

    $registry->register(new DraftAwareProjectionRegistration(
        aggregateType: 'release_probe',
        projectionClass: ReleaseContentsProjection::class,
        table: 'release_projection_probe_live',
        releasePreview: new ReleasePreviewDefinition(
            aggregateType: 'release_probe',
            payloadColumn: 'preview_payload',
            aggregateVersionColumn: 'preview_version',
            driverClass: ReleaseProjectionProbePreviewDriver::class,
        ),
    ));

    expect($registry->releasePreviewFor('release_probe')?->payloadColumn)->toBe('preview_payload')
        ->and($registry->releasePreviewFor('release_probe')?->aggregateVersionColumn)->toBe('preview_version')
        ->and($registry->releasePreviewFor('release_probe')?->driverClass)->toBe(ReleaseProjectionProbePreviewDriver::class);
});

it('projects the release aggregate lifecycle and dependencies', function (): void {
    $store = app(EventStore::class);
    $releaseId = (string) Str::uuid7();
    $scheduledFor = new DateTimeImmutable('2026-05-20T09:00:00Z');

    $store->append(
        Release::create('Spring launch', ['release-foundation']),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );

    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));

    $store->append($release->rename('Spring launch v2'), Release::TYPE, $releaseId, expectedAggregateVersion: 1);

    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));

    $store->append($release->schedule($scheduledFor), Release::TYPE, $releaseId, expectedAggregateVersion: 2);
    $store->append($release->publish(), Release::TYPE, $releaseId, expectedAggregateVersion: 3);

    $row = DB::table('releases')->where('id', $releaseId)->first();
    $dependencies = DB::table('release_dependencies')
        ->where('release_id', $releaseId)
        ->pluck('depends_on_release_id')
        ->all();

    expect($row?->name)->toBe('Spring launch v2')
        ->and($row?->status)->toBe(Release::STATUS_PUBLISHED)
        ->and((string) $row?->scheduled_for)->toContain('2026-05-20')
        ->and($dependencies)->toBe(['release-foundation']);
});

it('rejects staged appends for missing and terminal releases', function (string $state, string $message): void {
    $store = app(EventStore::class);
    $releaseId = (string) Str::uuid7();
    $probeId = (string) Str::uuid7();

    if ($state !== 'missing') {
        $store->append(
            Release::create('Guarded release'),
            Release::TYPE,
            $releaseId,
            expectedAggregateVersion: 0,
        );

        $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));

        $store->append(
            $state === 'cancelled' ? $release->cancel('stop') : $release->publish(),
            Release::TYPE,
            $releaseId,
            expectedAggregateVersion: 1,
        );
    }

    expect(function () use ($store, $probeId, $releaseId): void {
        $store->append(
            new ReleaseProjectionProbeCreated($probeId, 'Preview only'),
            'release_probe',
            $probeId,
            expectedAggregateVersion: 0,
            context: new AppendContext(releaseId: $releaseId),
        );
    })->toThrow(LogicException::class, $message);
})->with([
    'missing' => ['missing', 'Cannot append staged events to missing release'],
    'cancelled' => ['cancelled', 'Cannot append staged events to cancelled release'],
    'published' => ['published', 'Cannot append staged events to published release'],
]);

it('locks the release projection row before appending a terminal release event', function (): void {
    if (DB::connection()->getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Concurrent row-lock assertion is postgres-specific.');
    }

    $store = app(EventStore::class);
    $releaseId = (string) Str::uuid7();

    $store->append(
        Release::create('Publish lock release'),
        Release::TYPE,
        $releaseId,
        expectedAggregateVersion: 0,
    );

    $secondaryConnection = 'release_lock_probe';
    $baseConfig = config('database.connections.'.config('database.default'));
    config()->set('database.connections.'.$secondaryConnection, $baseConfig);
    DB::purge($secondaryConnection);

    $locker = DB::connection($secondaryConnection);
    $locker->beginTransaction();
    $locker->table('releases')
        ->where('id', $releaseId)
        ->lockForUpdate()
        ->first(['id']);

    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));

    DB::statement("SET lock_timeout = '250ms'");

    try {
        expect(fn () => $store->append(
            $release->publish(),
            Release::TYPE,
            $releaseId,
            expectedAggregateVersion: 1,
        ))->toThrow(QueryException::class, 'lock timeout');
    } finally {
        DB::statement('SET lock_timeout = DEFAULT');

        if ($locker->transactionLevel() > 0) {
            $locker->rollBack();
        }

        DB::disconnect($secondaryConnection);
        config()->offsetUnset('database.connections.'.$secondaryConnection);
    }
});

it('enforces release terminal transitions in memory', function (): void {
    $cancelled = Release::reconstitute([
        Release::create('Cancelled release'),
        new ReleaseCancelled(reason: 'dependency failed', cancelledAt: new DateTimeImmutable('2026-05-20T09:00:00Z')),
    ]);

    $publishedSeed = Release::reconstitute([
        Release::create('Published release'),
    ]);
    $published = Release::reconstitute([
        Release::create('Published release'),
        $publishedSeed->publish(new DateTimeImmutable('2026-05-20T09:00:00Z')),
    ]);

    expect(fn () => $cancelled->publish())->toThrow(LogicException::class)
        ->and(fn () => $published->schedule(new DateTimeImmutable('2026-05-21T09:00:00Z')))->toThrow(LogicException::class);
});

it('keeps staged release events out of live projections and live streams while tracking release preview state', function (): void {
    $store = app(EventStore::class);
    $probeId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    $store->append(
        new ReleaseProjectionProbeCreated($probeId, 'Live name'),
        'release_probe',
        $probeId,
        expectedAggregateVersion: 0,
    );
    $store->append(Release::create('Preview release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new ReleaseProjectionProbeRenamed($probeId, 'Release draft A'),
        'release_probe',
        $probeId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );
    $store->append(
        new ReleaseProjectionProbeRenamed($probeId, 'Release draft B'),
        'release_probe',
        $probeId,
        expectedAggregateVersion: 1,
        context: new AppendContext(releaseId: $releaseId),
    );

    $liveRow = DB::table('release_projection_probe_live')->where('probe_id', $probeId)->first();
    $previewRow = DB::table('release_projection_probe_preview')
        ->where('release_id', $releaseId)
        ->where('probe_id', $probeId)
        ->first();

    $liveEvents = iterator_to_array($store->loadStream('release_probe', $probeId), false);
    $releaseEvents = iterator_to_array($store->loadReleaseStream($releaseId, 'release_probe', $probeId), false);
    $releaseVersionRow = DB::table(ReleaseAggregateVersionStore::TABLE)
        ->where('release_id', $releaseId)
        ->where('aggregate_type', 'release_probe')
        ->where('aggregate_id', $probeId)
        ->first();

    expect($liveRow?->name)->toBe('Live name')
        ->and($previewRow?->name)->toBe('Release draft B')
        ->and((int) $previewRow?->release_version)->toBe(2)
        ->and((int) $previewRow?->live_aggregate_version)->toBe(2)
        ->and((int) ($releaseVersionRow?->version ?? 0))->toBe(2)
        ->and($liveEvents)->toHaveCount(1)
        ->and($releaseEvents)->toHaveCount(2)
        ->and(ReleaseContentsProjection::query()->where('release_id', $releaseId)->count())->toBe(1);
});

it('cleans staged preview rows and release contents when a release is cancelled', function (): void {
    $store = app(EventStore::class);
    $probeId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    $store->append(
        new ReleaseProjectionProbeCreated($probeId, 'Live name'),
        'release_probe',
        $probeId,
        expectedAggregateVersion: 0,
    );
    $store->append(Release::create('Release cleanup'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);
    $store->append(
        new ReleaseProjectionProbeRenamed($probeId, 'Release draft'),
        'release_probe',
        $probeId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    );

    $release = Release::reconstitute($store->loadStream(Release::TYPE, $releaseId));

    $store->append($release->cancel('stop'), Release::TYPE, $releaseId, expectedAggregateVersion: 1);

    expect(DB::table('release_projection_probe_preview')->where('release_id', $releaseId)->count())->toBe(0)
        ->and(DB::table(ReleaseAggregateVersionStore::TABLE)->where('release_id', $releaseId)->count())->toBe(0)
        ->and(ReleaseContentsProjection::query()->where('release_id', $releaseId)->count())->toBe(0);
});

it('fails loudly when a staged aggregate type has no registered release preview driver', function (): void {
    $store = app(EventStore::class);
    $probeId = (string) Str::uuid7();
    $releaseId = (string) Str::uuid7();

    $store->append(Release::create('Unknown preview release'), Release::TYPE, $releaseId, expectedAggregateVersion: 0);

    expect(fn () => $store->append(
        new UnregisteredReleaseProjectionProbeCreated($probeId, 'Unknown'),
        'unknown_release_probe',
        $probeId,
        expectedAggregateVersion: 0,
        context: new AppendContext(releaseId: $releaseId),
    ))->toThrow(UnsupportedReleaseProjectionException::class);
});
