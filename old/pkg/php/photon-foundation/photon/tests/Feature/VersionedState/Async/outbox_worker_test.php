<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Jobs\DrainEventOutbox;
use Init\Photon\VersionedState\Async\AsyncProjector;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\OutboxWorker;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\ReadOnlyProjection;
use Init\Photon\VersionedState\Telemetry\InMemoryExporter;
use Init\Photon\VersionedState\Telemetry\MetricNames;
use Init\Photon\VersionedState\Telemetry\Metrics;

class AsyncProfileReadModel extends Model
{
    use ReadOnlyProjection;

    protected $table = 'async_profile_read_models';

    protected $guarded = [];

    public $timestamps = false;

    protected $primaryKey = 'profile_id';

    public $incrementing = false;

    protected $keyType = 'string';
}

final class AsyncProfileCreated extends Event
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $name,
        ?string $eventId = null,
        ?\Init\Photon\VersionedState\EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}

final class AsyncProfileProjector extends AsyncProjector
{
    public function applyAsyncProfileCreated(AsyncProfileCreated $event): void
    {
        $this->once($event, function () use ($event): void {
            AsyncProfileReadModel::query()->updateOrCreate(
                ['profile_id' => $event->profileId],
                ['name' => $event->name, 'version' => 1],
            );
        });
    }
}

final class FailingAsyncProfileProjector extends AsyncProjector
{
    public function applyAsyncProfileCreated(AsyncProfileCreated $event): void
    {
        $this->once($event, function (): void {
            throw new RuntimeException('async projector exploded');
        });
    }
}

final class FailingOnceAsyncProfileProjector extends AsyncProjector
{
    private bool $hasFailed = false;

    public function applyAsyncProfileCreated(AsyncProfileCreated $event): void
    {
        $this->once($event, function () use ($event): void {
            if (! $this->hasFailed) {
                $this->hasFailed = true;

                throw new RuntimeException('temporary async failure');
            }

            AsyncProfileReadModel::query()->updateOrCreate(
                ['profile_id' => $event->profileId],
                ['name' => $event->name, 'version' => 1],
            );
        });
    }
}

final class FailingSyncProfileProjector extends Projector
{
    protected function applyAsyncProfileCreated(AsyncProfileCreated $event): void
    {
        throw new RuntimeException('sync projector exploded');
    }
}

beforeEach(function (): void {
    Schema::create('async_profile_read_models', function (Blueprint $table): void {
        $table->uuid('profile_id')->primary();
        $table->string('name');
        $table->unsignedInteger('version')->default(0);
    });

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(AsyncProfileCreated::class);
    config([
        'queue.default' => 'sync',
        'photon.versioned_state.async.dispatch_drain_job' => false,
    ]);

    $exporter = new InMemoryExporter;
    app()->instance(InMemoryExporter::class, $exporter);
    app()->instance(Metrics::class, $exporter);
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OutboxWorker::class);
});

afterEach(function (): void {
    Schema::dropIfExists('async_profile_read_models');
});

it('enqueues one outbox row per async projector and delivers it idempotently in append_order', function (): void {
    /** @var AsyncProjectorRegistry $registry */
    $registry = app(AsyncProjectorRegistry::class);
    $registry->register(new AsyncProfileProjector);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $store->append(new AsyncProfileCreated($profileId, 'Ada'), 'async_profile', $profileId, 0);

    expect(DB::table('event_outbox')->count())->toBe(1)
        ->and(AsyncProfileReadModel::query()->count())->toBe(0);

    /** @var OutboxWorker $worker */
    $worker = app(OutboxWorker::class);

    expect($worker->runOnce())->toBe(1)
        ->and($worker->runOnce())->toBe(0);

    expect(AsyncProfileReadModel::query()->find($profileId)?->name)->toBe('Ada');
    expect(DB::table('event_outbox')->whereNotNull('processed_at')->count())->toBe(1);

    /** @var InMemoryExporter $exporter */
    $exporter = app(InMemoryExporter::class);
    expect($exporter->histogramValues(MetricNames::PROJECTION_LAG, ['projector' => AsyncProfileProjector::class]))
        ->toHaveCount(1);
});

it('isolates async projector failures per target row and leaves successful deliveries processed', function (): void {
    /** @var AsyncProjectorRegistry $registry */
    $registry = app(AsyncProjectorRegistry::class);
    $registry->register(new AsyncProfileProjector);
    $registry->register(new FailingAsyncProfileProjector);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $store->append(new AsyncProfileCreated($profileId, 'Ada'), 'async_profile', $profileId, 0);

    /** @var OutboxWorker $worker */
    $worker = app(OutboxWorker::class);
    expect($worker->runOnce(limit: 10))->toBe(1);

    expect(AsyncProfileReadModel::query()->find($profileId)?->name)->toBe('Ada');

    $rows = DB::table('event_outbox')
        ->orderBy('projector')
        ->get(['projector', 'processed_at', 'attempt_count', 'last_error']);

    $successful = $rows->firstWhere('projector', AsyncProfileProjector::class);
    $failed = $rows->firstWhere('projector', FailingAsyncProfileProjector::class);

    expect($successful?->processed_at)->not->toBeNull()
        ->and((int) ($failed?->attempt_count ?? 0))->toBe(1)
        ->and((string) ($failed?->last_error ?? ''))->toContain(RuntimeException::class)
        ->and((string) ($failed?->last_error ?? ''))->toContain('[incident:')
        ->and((string) ($failed?->last_error ?? ''))->not->toContain('async projector exploded');
});

it('rolls back event and outbox writes when append fails after async rows were enqueued', function (): void {
    /** @var AsyncProjectorRegistry $asyncProjectors */
    $asyncProjectors = app(AsyncProjectorRegistry::class);
    $asyncProjectors->register(new AsyncProfileProjector);

    /** @var ProjectorRegistry $syncProjectors */
    $syncProjectors = app(ProjectorRegistry::class);
    $syncProjectors->register(new FailingSyncProfileProjector);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();

    expect(fn () => $store->append(new AsyncProfileCreated($profileId, 'Rollback Ada'), 'async_profile', $profileId, 0))
        ->toThrow(RuntimeException::class, 'sync projector exploded');

    expect(DB::table('photon_events')->count())->toBe(0)
        ->and(DB::table('event_outbox')->count())->toBe(0)
        ->and(AsyncProfileReadModel::query()->count())->toBe(0);
});

it('drains outbox rows through the queued job entrypoint after append commit', function (): void {
    config(['photon.versioned_state.async.dispatch_drain_job' => true]);
    app()->forgetInstance(EventStore::class);

    /** @var AsyncProjectorRegistry $registry */
    $registry = app(AsyncProjectorRegistry::class);
    $registry->register(new AsyncProfileProjector);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $store->append(new AsyncProfileCreated($profileId, 'Queued Ada'), 'async_profile', $profileId, 0);

    expect(AsyncProfileReadModel::query()->find($profileId)?->name)->toBe('Queued Ada')
        ->and(DB::table('event_outbox')->whereNotNull('processed_at')->count())->toBe(1);
});

it('supports filtered synchronous catch-up through the queued drain job', function (): void {
    /** @var AsyncProjectorRegistry $registry */
    $registry = app(AsyncProjectorRegistry::class);
    $registry->register(new AsyncProfileProjector);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $event = new AsyncProfileCreated($profileId, 'Barrier Ada');
    $store->append($event, 'async_profile', $profileId, 0);

    expect(AsyncProfileReadModel::query()->find($profileId))->toBeNull();

    DrainEventOutbox::dispatchSync(limit: 10, projectors: [AsyncProfileProjector::class], untilEventId: $event->eventId);

    expect(AsyncProfileReadModel::query()->find($profileId)?->name)->toBe('Barrier Ada')
        ->and(DB::table('event_outbox')->whereNotNull('processed_at')->count())->toBe(1);
});

it('releases the queued drain job when retryable rows remain and succeeds on the next execution', function (): void {
    /** @var AsyncProjectorRegistry $registry */
    $registry = app(AsyncProjectorRegistry::class);
    $registry->register(new FailingOnceAsyncProfileProjector);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $store->append(new AsyncProfileCreated($profileId, 'Retry Ada'), 'async_profile', $profileId, 0);

    $job = (new DrainEventOutbox(limit: 10))->withFakeQueueInteractions();
    /** @var OutboxWorker $worker */
    $worker = app(OutboxWorker::class);
    $job->handle($worker);

    $job->assertReleased(1);
    expect(AsyncProfileReadModel::query()->find($profileId))->toBeNull();

    DB::table('event_outbox')
        ->where('projector', FailingOnceAsyncProfileProjector::class)
        ->update([
            'available_at' => now()->subSecond(),
            'lock_expires_at' => null,
        ]);

    $retryJob = (new DrainEventOutbox(limit: 10))->withFakeQueueInteractions();
    $retryJob->handle($worker);

    $retryJob->assertNotReleased();
    expect(AsyncProfileReadModel::query()->find($profileId)?->name)->toBe('Retry Ada')
        ->and(DB::table('event_outbox')->where('projector', FailingOnceAsyncProfileProjector::class)->whereNotNull('processed_at')->count())->toBe(1);
});
