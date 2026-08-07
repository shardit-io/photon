<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Async;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\Async\AsyncProjector;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\OutboxWorker;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Tests\TestCase;

final class OutboxWorkerFailureProfileReadModel extends Model
{
    protected $table = 'outbox_worker_failure_profile_reads';

    protected $guarded = [];

    public $timestamps = false;

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';
}

final class OutboxWorkerFailureProfileCreated extends Event
{
    public function __construct(
        public readonly string $profileId,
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

final class HealthyAsyncProfileProjector extends AsyncProjector
{
    public function applyOutboxWorkerFailureProfileCreated(OutboxWorkerFailureProfileCreated $event): void
    {
        $this->once($event, function () use ($event): void {
            OutboxWorkerFailureProfileReadModel::query()->updateOrCreate(
                ['id' => $event->profileId],
                ['name' => $event->name, 'version' => 1],
            );
        });
    }
}

final class DeadLetteringAsyncProfileProjector extends AsyncProjector
{
    public function applyOutboxWorkerFailureProfileCreated(OutboxWorkerFailureProfileCreated $event): void
    {
        $this->once($event, function (): void {
            throw new \RuntimeException('poison async row');
        });
    }
}

final class OutboxWorkerFailureHandlingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('outbox_worker_failure_profile_reads', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->unsignedInteger('version')->default(0);
        });

        config()->set('photon.versioned_state.async.dispatch_drain_job', false);
        config()->set('photon.versioned_state.async.max_attempts', 1);
        $this->app->forgetInstance(AsyncProjectorRegistry::class);
        $this->app->forgetInstance(EventStore::class);
        $this->app->forgetInstance(OutboxWorker::class);

        $this->app->make(EventTypeRegistry::class)->register(OutboxWorkerFailureProfileCreated::class);
        $registry = $this->app->make(AsyncProjectorRegistry::class);
        $registry->register(new DeadLetteringAsyncProfileProjector);
        $registry->register(new HealthyAsyncProfileProjector);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('outbox_worker_failure_profile_reads');

        parent::tearDown();
    }

    public function test_poison_outbox_rows_are_dead_lettered_without_blocking_later_rows(): void
    {
        $profileId = (string) Str::uuid7();

        $store = $this->app->make(EventStore::class);
        $event = new OutboxWorkerFailureProfileCreated($profileId, 'Healthy');
        $store->append($event, 'failure_profile', $profileId, 0);
        $this->replaceOutboxRowsForEvent($event->eventId, [
            DeadLetteringAsyncProfileProjector::class,
            HealthyAsyncProfileProjector::class,
        ]);

        $worker = $this->app->make(OutboxWorker::class);
        $worker->runForProjectors([
            DeadLetteringAsyncProfileProjector::class,
            HealthyAsyncProfileProjector::class,
        ], limit: 10);

        $poisonRow = DB::table('event_outbox')
            ->where('projector', DeadLetteringAsyncProfileProjector::class)
            ->where('aggregate_id', $profileId)
            ->first();

        $healthyRow = DB::table('event_outbox')
            ->where('projector', HealthyAsyncProfileProjector::class)
            ->where('aggregate_id', $profileId)
            ->first();

        self::assertSame('Healthy', OutboxWorkerFailureProfileReadModel::query()->findOrFail($profileId)->name);
        self::assertNotNull($poisonRow);
        self::assertNotNull($healthyRow);
        self::assertSame(1, (int) $poisonRow->attempt_count);
        self::assertNotNull($poisonRow->processed_at);
        self::assertNotNull($poisonRow->dead_lettered_at);
        self::assertNull($poisonRow->available_at);
        self::assertNull($poisonRow->claim_token);
        self::assertStringContainsString(\RuntimeException::class, (string) $poisonRow->last_error);
        self::assertStringContainsString('[incident:', (string) $poisonRow->last_error);
        self::assertNotNull($healthyRow->processed_at);
        self::assertNull($healthyRow->dead_lettered_at);
        self::assertNull($worker->nextDrainDelaySeconds([
            DeadLetteringAsyncProfileProjector::class,
            HealthyAsyncProfileProjector::class,
        ]));
        self::assertSame(0, $worker->runForProjectors([
            DeadLetteringAsyncProfileProjector::class,
            HealthyAsyncProfileProjector::class,
        ], limit: 10));
        self::assertSame(0, DB::table('event_outbox')
            ->whereIn('projector', [
                DeadLetteringAsyncProfileProjector::class,
                HealthyAsyncProfileProjector::class,
            ])
            ->whereNull('processed_at')
            ->count());
        self::assertSame(1, DB::table('event_outbox')
            ->where('projector', DeadLetteringAsyncProfileProjector::class)
            ->whereNotNull('dead_lettered_at')
            ->count());
    }

    public function test_outbox_rows_retry_before_dead_lettering_and_later_rows_continue(): void
    {
        config()->set('photon.versioned_state.async.max_attempts', 2);
        $this->app->forgetInstance(EventStore::class);
        $this->app->forgetInstance(OutboxWorker::class);

        $poisonProfileId = (string) Str::uuid7();
        $healthyProfileId = (string) Str::uuid7();

        $store = $this->app->make(EventStore::class);
        $poisonEvent = new OutboxWorkerFailureProfileCreated($poisonProfileId, 'Poison');
        $healthyEvent = new OutboxWorkerFailureProfileCreated($healthyProfileId, 'Healthy');
        $store->append($poisonEvent, 'failure_profile', $poisonProfileId, 0);
        $store->append($healthyEvent, 'failure_profile', $healthyProfileId, 0);
        $this->replaceOutboxRowsForEvent($poisonEvent->eventId, [
            DeadLetteringAsyncProfileProjector::class,
        ]);
        $this->replaceOutboxRowsForEvent($healthyEvent->eventId, [
            HealthyAsyncProfileProjector::class,
        ]);

        $worker = $this->app->make(OutboxWorker::class);
        $worker->runForProjectors([
            DeadLetteringAsyncProfileProjector::class,
        ], limit: 1);

        $retryableRow = DB::table('event_outbox')
            ->where('projector', DeadLetteringAsyncProfileProjector::class)
            ->where('aggregate_id', $poisonProfileId)
            ->first();

        $healthyRow = DB::table('event_outbox')
            ->where('projector', HealthyAsyncProfileProjector::class)
            ->where('aggregate_id', $healthyProfileId)
            ->first();

        self::assertNotNull($retryableRow);
        self::assertNotNull($healthyRow);
        self::assertSame(1, (int) $retryableRow->attempt_count);
        self::assertNull($retryableRow->processed_at);
        self::assertNull($retryableRow->dead_lettered_at);
        self::assertNotNull($retryableRow->available_at);
        self::assertStringContainsString(\RuntimeException::class, (string) $retryableRow->last_error);
        self::assertNull(OutboxWorkerFailureProfileReadModel::query()->find($healthyProfileId));
        self::assertNull($healthyRow->processed_at);

        DB::table('event_outbox')
            ->where('id', $retryableRow->id)
            ->update([
                'available_at' => now()->subSecond(),
                'updated_at' => now(),
            ]);

        $worker->runForProjectors([
            DeadLetteringAsyncProfileProjector::class,
            HealthyAsyncProfileProjector::class,
        ], limit: 10);

        $deadLetteredRow = DB::table('event_outbox')
            ->where('id', $retryableRow->id)
            ->first();

        self::assertNotNull($deadLetteredRow);
        self::assertSame(2, (int) $deadLetteredRow->attempt_count);
        self::assertNotNull($deadLetteredRow->dead_lettered_at);
        self::assertNotNull($deadLetteredRow->processed_at);
        self::assertNull($deadLetteredRow->available_at);
        self::assertSame('Healthy', OutboxWorkerFailureProfileReadModel::query()->findOrFail($healthyProfileId)->name);
        self::assertNotNull(DB::table('event_outbox')
            ->where('projector', HealthyAsyncProfileProjector::class)
            ->where('aggregate_id', $healthyProfileId)
            ->value('processed_at'));
        self::assertSame(0, DB::table('event_outbox')
            ->whereIn('projector', [
                DeadLetteringAsyncProfileProjector::class,
                HealthyAsyncProfileProjector::class,
            ])
            ->whereNull('processed_at')
            ->count());
    }

    /**
     * @param  list<class-string<AsyncProjector>>  $projectors
     */
    private function replaceOutboxRowsForEvent(string $eventId, array $projectors): void
    {
        $projectorsToDelete = array_values(array_unique(array_merge([
            DeadLetteringAsyncProfileProjector::class,
            HealthyAsyncProfileProjector::class,
        ], $projectors)));

        DB::table('event_outbox')
            ->where('event_id', $eventId)
            ->whereIn('projector', $projectorsToDelete)
            ->delete();

        foreach ($projectors as $projector) {
            $this->queueOutboxRow($projector, $eventId);
        }
    }

    private function queueOutboxRow(string $projector, string $eventId): void
    {
        $eventRow = DB::table('photon_events')
            ->where('event_id', $eventId)
            ->first([
                'append_order',
                'aggregate_type',
                'aggregate_id',
                'aggregate_version',
                'recorded_at',
                'event_type',
            ]);

        self::assertNotNull($eventRow);

        DB::table('event_outbox')->insert([
            'projector' => $projector,
            'event_id' => $eventId,
            'append_order' => (int) $eventRow->append_order,
            'aggregate_type' => (string) $eventRow->aggregate_type,
            'aggregate_id' => (string) $eventRow->aggregate_id,
            'aggregate_version' => (int) $eventRow->aggregate_version,
            'event_type' => (string) $eventRow->event_type,
            'recorded_at' => $eventRow->recorded_at,
            'attempt_count' => 0,
            'available_at' => now()->subSecond(),
            'claimed_at' => null,
            'lock_expires_at' => null,
            'claim_token' => null,
            'processed_at' => null,
            'dead_lettered_at' => null,
            'last_error' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
