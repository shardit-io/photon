<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Init\Photon\Filament\EventSourcedPages;
use Init\Photon\Filament\EventSourcedResource;
use Init\Photon\Filament\Releases\ReleaseResource;
use Init\Photon\Generated\GeneratedAggregateRegistry;
use Init\Photon\Http\Support\PhotonPageReadYourWritesTargetResolver;
use Init\Photon\Pages\Aggregates\Document;
use Init\Photon\Pages\Aggregates\DocumentBody;
use Init\Photon\Pages\Events\DocumentBodyApplied;
use Init\Photon\Pages\Events\DocumentBodyLinked;
use Init\Photon\Pages\Events\DocumentBodyProvisioned;
use Init\Photon\Pages\Events\DocumentBodyRebound;
use Init\Photon\Pages\Events\DocumentCreated;
use Init\Photon\Pages\Events\DocumentMetadataUpdated;
use Init\Photon\Pages\Projectors\DocumentProjector;
use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\Async\AggregateStateReadBarrier;
use Init\Photon\VersionedState\Async\AsyncProjector;
use Init\Photon\VersionedState\Async\AsyncProjectorRegistry;
use Init\Photon\VersionedState\Async\OutboxWorker;
use Init\Photon\VersionedState\Async\ReadBarrierRegistry;
use Init\Photon\VersionedState\Async\ReadModelBarrierUnsatisfiedException;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\CorrectionEvent;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;

class HttpGuardedProfileReadModel extends Model
{
    protected $table = 'http_guarded_profile_read_models';

    protected $guarded = [];

    public $timestamps = false;

    protected $primaryKey = 'id';

    public $incrementing = false;

    protected $keyType = 'string';
}

final class HttpGuardedProfileCreated extends Event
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

final class GeneratedAsyncGuardedCommand extends Command {}

final class GeneratedAsyncGuardedAggregate extends Aggregate {}

final class GeneratedAsyncGuardedCorrected extends CorrectionEvent
{
    public function __construct(
        public readonly string $profileId,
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

final class GeneratedAsyncGuardedProjector extends AsyncProjector {}

final class GeneratedAsyncGuardedHandler {}

final class GeneratedAsyncGuardedResource extends EventSourcedResource
{
    protected static ?string $model = HttpGuardedProfileReadModel::class;

    public static function eventSourcedPages(): EventSourcedPages
    {
        return EventSourcedPages::record(
            'GeneratedAsyncGuardedListPage',
            null,
            'GeneratedAsyncGuardedEditPage',
        );
    }

    public static function commandForCreate(array $data, string $newId): Command
    {
        return new GeneratedAsyncGuardedCommand(0);
    }

    public static function commandForUpdate(Model $record, array $data): Command
    {
        return new GeneratedAsyncGuardedCommand((int) ($record->version ?? 0));
    }

    public static function commandForDelete(Model $record): Command
    {
        return new GeneratedAsyncGuardedCommand((int) ($record->version ?? 0));
    }
}

/**
 * @param  array<string, array<string, mixed>>  $definitions
 */
function injectGeneratedAggregateDefinitions(array $definitions): void
{
    GeneratedAggregateRegistry::flushDefinitionsCache();
    GeneratedAggregateRegistry::validatedDefinitions(app());

    foreach ([
        'cachedDefinitions' => $definitions,
        'cachedValidatedDefinitions' => $definitions,
    ] as $property => $value) {
        (new ReflectionProperty(GeneratedAggregateRegistry::class, $property))
            ->setValue($value);
    }
}

beforeEach(function (): void {
    Schema::create('http_guarded_profile_read_models', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->string('name');
        $table->unsignedInteger('version')->default(0);
    });

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(HttpGuardedProfileCreated::class);
});

afterEach(function (): void {
    app()->forgetInstance(OutboxWorker::class);
    GeneratedAggregateRegistry::flushDefinitionsCache();
    Schema::dropIfExists('http_guarded_profile_read_models');
});

it('drains the matching outbox scope during aggregate barrier catch-up', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $event = new HttpGuardedProfileCreated($profileId, 'Ada');
    $store->append($event, 'http_guarded_profile', $profileId, 0);
    $projector = 'tests.http.guarded.projector';

    $eventRow = DB::table('photon_events')
        ->where('event_id', $event->eventId)
        ->first(['aggregate_type', 'append_order', 'recorded_at']);

    expect($eventRow)->not->toBeNull();

    $appendOrder = (int) $eventRow->append_order;

    DB::table('event_outbox')->insert([
        'projector' => $projector,
        'event_id' => $event->eventId,
        'aggregate_type' => (string) $eventRow->aggregate_type,
        'aggregate_id' => $profileId,
        'aggregate_version' => 1,
        'event_type' => HttpGuardedProfileCreated::class,
        'recorded_at' => $eventRow->recorded_at,
        'append_order' => $appendOrder,
        'attempt_count' => 0,
        'processed_at' => null,
        'available_at' => now(),
        'claimed_at' => null,
        'lock_expires_at' => null,
        'claim_token' => null,
        'last_error' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(HttpGuardedProfileReadModel::query()->find($profileId))->toBeNull()
        ->and(DB::table('event_outbox')
            ->where('aggregate_id', $profileId)
            ->where('projector', $projector)
            ->where('event_id', $event->eventId)
            ->whereNull('processed_at')
            ->count())->toBe(1);

    $spy = new class($profileId)
    {
        public array $calls = [];

        public function __construct(private readonly string $profileId) {}

        public function runForProjectors(
            array $projectors,
            ?string $untilEventId = null,
            int $limit = 100,
            array $aggregateIds = [],
        ): int {
            $this->calls[] = [
                'projectors' => $projectors,
                'untilEventId' => $untilEventId,
                'limit' => $limit,
                'aggregateIds' => $aggregateIds,
            ];

            HttpGuardedProfileReadModel::query()->updateOrCreate(
                ['id' => $this->profileId],
                ['name' => 'Ada', 'version' => 1],
            );

            DB::table('event_outbox')
                ->where('aggregate_id', $this->profileId)
                ->update([
                    'processed_at' => now(),
                    'updated_at' => now(),
                ]);

            return 1;
        }
    };

    app()->instance(OutboxWorker::class, $spy);

    $barrier = new AggregateStateReadBarrier(
        app('db')->connection(),
        'http.guarded.profile.detail',
        HttpGuardedProfileReadModel::class,
        relevantProjectors: [$projector],
    );

    $barrier->catchUp(['id' => $profileId], $event->eventId);

    expect($spy->calls)->toHaveCount(1)
        ->and($spy->calls[0]['projectors'])->toBe([$projector])
        ->and($spy->calls[0]['untilEventId'])->toBe($event->eventId)
        ->and($spy->calls[0]['aggregateIds'])->toBe([$profileId])
        ->and($spy->calls[0]['limit'])->toBe(100)
        ->and(HttpGuardedProfileReadModel::query()->findOrFail($profileId)->name)->toBe('Ada');

    expect(DB::table('event_outbox')
        ->where('aggregate_id', $profileId)
        ->where('projector', $projector)
        ->where('append_order', '<=', $appendOrder)
        ->whereNull('processed_at')
        ->count())->toBe(0);
});

it('uses the outbox aggregate index for the catch-up predicate', function (): void {
    $aggregateId = (string) Str::uuid7();
    DB::statement('set enable_seqscan = off');
    DB::table('event_outbox')->insert([
        'projector' => DocumentProjector::class,
        'event_id' => (string) Str::uuid7(),
        'aggregate_type' => 'benchmark',
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => 'benchmark',
        'recorded_at' => now(),
        'append_order' => 1,
        'attempt_count' => 0,
        'processed_at' => null,
        'available_at' => now(),
        'claimed_at' => null,
        'lock_expires_at' => null,
        'claim_token' => null,
        'last_error' => null,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $plan = collect(DB::select(
        'EXPLAIN SELECT 1 FROM event_outbox WHERE projector = ? AND aggregate_id = ? AND append_order <= ? AND processed_at IS NULL',
        [DocumentProjector::class, $aggregateId, 1],
    ))->pluck('QUERY PLAN')->implode("\n");

    expect($plan)
        ->toContain('event_outbox_pending_projector_aggregate_append_idx')
        ->toContain('Index Only Scan');
});

it('keeps the aggregate barrier unsatisfied when the relevant outbox row dead-lettered', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $created = new HttpGuardedProfileCreated($profileId, 'Ada');
    $store->append($created, 'http_guarded_profile', $profileId, 0);
    $updated = new HttpGuardedProfileCreated($profileId, 'Ada v2');
    $store->append($updated, 'http_guarded_profile', $profileId, 1);
    $projector = 'tests.http.guarded.dead-letter';

    HttpGuardedProfileReadModel::query()->create([
        'id' => $profileId,
        'name' => 'Ada',
        'version' => 1,
    ]);

    $eventRow = DB::table('photon_events')
        ->where('event_id', $updated->eventId)
        ->first(['aggregate_type', 'append_order', 'recorded_at']);

    expect($eventRow)->not->toBeNull();

    DB::table('event_outbox')->insert([
        'projector' => $projector,
        'event_id' => $updated->eventId,
        'aggregate_type' => (string) $eventRow->aggregate_type,
        'aggregate_id' => $profileId,
        'aggregate_version' => 2,
        'event_type' => HttpGuardedProfileCreated::class,
        'recorded_at' => $eventRow->recorded_at,
        'append_order' => (int) $eventRow->append_order,
        'attempt_count' => 2,
        'processed_at' => now(),
        'dead_lettered_at' => now(),
        'available_at' => null,
        'claimed_at' => null,
        'lock_expires_at' => null,
        'claim_token' => null,
        'last_error' => RuntimeException::class.' [incident:test-dead-letter]',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $barrier = new AggregateStateReadBarrier(
        app('db')->connection(),
        'http.guarded.profile.detail',
        HttpGuardedProfileReadModel::class,
        relevantProjectors: [$projector],
    );

    expect($barrier->hasSatisfied(['id' => $profileId], $updated->eventId))->toBeFalse()
        ->and(fn () => $barrier->catchUp(['id' => $profileId], $updated->eventId))
        ->toThrow(ReadModelBarrierUnsatisfiedException::class);
});

it('uses the dead-letter aggregate index for scoped barrier probes', function (): void {
    $aggregateId = (string) Str::uuid7();
    DB::statement('set enable_seqscan = off');
    DB::table('event_outbox')->insert([
        'projector' => DocumentProjector::class,
        'event_id' => (string) Str::uuid7(),
        'aggregate_type' => 'benchmark',
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 2,
        'event_type' => 'benchmark',
        'recorded_at' => now(),
        'append_order' => 2,
        'attempt_count' => 2,
        'processed_at' => now(),
        'dead_lettered_at' => now(),
        'available_at' => null,
        'claimed_at' => null,
        'lock_expires_at' => null,
        'claim_token' => null,
        'last_error' => 'dead-letter',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $plan = collect(DB::select(
        'EXPLAIN SELECT 1 FROM event_outbox WHERE aggregate_id = ? AND append_order <= ? AND dead_lettered_at IS NOT NULL AND projector IN (?)',
        [$aggregateId, 2, DocumentProjector::class],
    ))->pluck('QUERY PLAN')->implode("\n");

    expect($plan)
        ->toContain('event_outbox_dead_letter_projector_aggregate_append_idx')
        ->not->toContain('Seq Scan')
        ->not->toContain('Filter:');
});

it('skips outbox probes when a surface explicitly has no async projectors', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $event = new HttpGuardedProfileCreated($profileId, 'Grace');
    $store->append($event, 'http_guarded_profile', $profileId, 0);

    HttpGuardedProfileReadModel::query()->create([
        'id' => $profileId,
        'name' => 'Grace',
        'version' => 1,
    ]);

    $barrier = new AggregateStateReadBarrier(
        app('db')->connection(),
        'http.guarded.profile.sync-only',
        HttpGuardedProfileReadModel::class,
        relevantProjectors: [],
    );

    $outboxQueries = [];
    DB::listen(static function (object $query) use (&$outboxQueries): void {
        if (str_contains((string) $query->sql, 'event_outbox')) {
            $outboxQueries[] = (string) $query->sql;
        }
    });

    expect($barrier->hasSatisfied(['id' => $profileId], $event->eventId))->toBeTrue();

    $barrier->catchUp(['id' => $profileId], $event->eventId);

    expect($outboxQueries)->toBe([]);
});

it('registers the release read barrier with an explicit empty async projector set', function (): void {
    $barrier = app(ReadBarrierRegistry::class)->for(ReleaseResource::readYourWritesSurface());
    $relevantProjectors = (new ReflectionProperty($barrier, 'relevantProjectors'))
        ->getValue($barrier);

    expect($relevantProjectors)->toBe([]);
});

it('wires generated async barriers to their owning projector and fails closed on dead letters', function (): void {
    injectGeneratedAggregateDefinitions([
        'GeneratedAsyncGuarded' => [
            'events' => [
                'created' => HttpGuardedProfileCreated::class,
                'updated' => HttpGuardedProfileCreated::class,
                'deleted' => HttpGuardedProfileCreated::class,
                'corrected' => GeneratedAsyncGuardedCorrected::class,
            ],
            'aggregate_type' => 'generated_async_guarded',
            'command' => GeneratedAsyncGuardedCommand::class,
            'handler' => GeneratedAsyncGuardedHandler::class,
            'projector' => GeneratedAsyncGuardedProjector::class,
            'projection' => HttpGuardedProfileReadModel::class,
            'aggregate' => GeneratedAsyncGuardedAggregate::class,
            'resource' => GeneratedAsyncGuardedResource::class,
            'draft_aware' => [
                'table' => 'http_guarded_profile_read_models',
                'primary_key' => 'id',
            ],
            'upcasters' => [],
            '__register_aggregate' => false,
            '__register_corrected_event' => false,
            '__register_resource' => true,
        ],
    ]);

    GeneratedAggregateRegistry::register(app());

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $profileId = (string) Str::uuid7();
    $event = new HttpGuardedProfileCreated($profileId, 'Tess');
    $store->append($event, 'generated_async_guarded', $profileId, 0);

    HttpGuardedProfileReadModel::query()->create([
        'id' => $profileId,
        'name' => 'Tess',
        'version' => 0,
    ]);

    DB::table('event_outbox')
        ->where('projector', GeneratedAsyncGuardedProjector::class)
        ->where('event_id', $event->eventId)
        ->update([
            'processed_at' => now(),
            'dead_lettered_at' => now(),
            'available_at' => null,
            'updated_at' => now(),
        ]);

    $barrier = app(ReadBarrierRegistry::class)->for(GeneratedAsyncGuardedResource::readYourWritesSurface());
    $relevantProjectors = (new ReflectionProperty($barrier, 'relevantProjectors'))
        ->getValue($barrier);

    expect(app(AsyncProjectorRegistry::class)->get(GeneratedAsyncGuardedProjector::class))
        ->toBeInstanceOf(GeneratedAsyncGuardedProjector::class)
        ->and($relevantProjectors)->toBe([GeneratedAsyncGuardedProjector::class])
        ->and($barrier->hasSatisfied(['id' => $profileId], $event->eventId))->toBeFalse()
        ->and(fn () => $barrier->catchUp(['id' => $profileId], $event->eventId))
        ->toThrow(ReadModelBarrierUnsatisfiedException::class);
});

it('uses keyed token metadata instead of photon_events probes for page read-your-writes lookups', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $documentId = (string) Str::uuid7();
    $bodyAggregateId = (string) Str::uuid7();
    $referenceId = (string) Str::uuid7();
    $route = '/ryw-plan-'.Str::lower(Str::random(8));

    $created = new DocumentCreated($documentId, 'plan-page', [
        'route' => $route,
        'name' => 'Plan page',
    ]);
    $store->append($created, Document::TYPE, $documentId, 0);
    $store->append(new DocumentBodyProvisioned('plan-page'), DocumentBody::TYPE, $bodyAggregateId, expectedAggregateVersion: null);
    $linked = new DocumentBodyLinked($referenceId, $bodyAggregateId);
    $store->append($linked, Document::TYPE, $documentId, 1);
    $bodyEvent = DocumentBodyApplied::forLocale(
        'en',
        'https://cdn.example.test/crdt-snapshots/ryw-plan/snapshot.json',
        8,
        hash('sha256', 'snapshot'),
        eventId: (string) Str::uuid7(),
    );
    $store->append($bodyEvent, DocumentBody::TYPE, $bodyAggregateId, null);

    $resolver = app(PhotonPageReadYourWritesTargetResolver::class);

    expect($resolver->resolve($created->eventId, $route))->toBe([
        'id' => $documentId,
        'surface' => PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE,
    ])->and($resolver->resolve($bodyEvent->eventId, $route))->toBe([
        'id' => $bodyAggregateId,
        'surface' => PhotonPageReadYourWritesTargetResolver::DOCUMENT_BODY_READ_SURFACE,
    ]);

    DB::statement('set enable_seqscan = off');

    $tokenPlan = collect(DB::select(
        'EXPLAIN SELECT surface, target_aggregate_id, route FROM photon_page_read_your_writes_tokens WHERE event_id = ?',
        [$bodyEvent->eventId],
    ))->pluck('QUERY PLAN')->implode("\n");

    DB::table('photon_page_read_your_writes_tokens')
        ->where('event_id', $created->eventId)
        ->delete();

    expect($resolver->resolve($created->eventId, $route))->toBe([
        'id' => $documentId,
        'surface' => PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE,
    ]);

    $documentFallbackPlan = collect(DB::select(
        'EXPLAIN SELECT target_aggregate_id, route FROM photon_page_read_your_writes_document_fallbacks WHERE event_id = ?',
        [$created->eventId],
    ))->pluck('QUERY PLAN')->implode("\n");

    // The barrier now reads the full guard-row shape so malformed null-path
    // rows fail closed instead of being inferred from guard_aggregate_id alone.
    $barrierPlan = collect(DB::select(
        'EXPLAIN SELECT outbox.aggregate_id, outbox.aggregate_version, outbox.append_order, outbox.recorded_at, guards.bumps_aggregate_version, guards.guard_aggregate_type, guards.guard_aggregate_id, guards.guard_aggregate_version FROM event_outbox AS outbox INNER JOIN photon_event_write_guards AS guards ON guards.event_id = outbox.event_id WHERE outbox.event_id = ? AND outbox.projector IN (?) ORDER BY outbox.id LIMIT 1',
        [$bodyEvent->eventId, DocumentProjector::class],
    ))->pluck('QUERY PLAN')->implode("\n");

    $appendOrder = (int) DB::table('photon_event_write_guards')
        ->where('event_id', $bodyEvent->eventId)
        ->value('append_order');
    $workerEventPlan = collect(DB::select(
        'EXPLAIN SELECT event_id, append_order, aggregate_type, aggregate_id, aggregate_version, event_type, schema_version, payload, metadata, parent_event_id, release_id, operation_id, correlation_id, effective_at, recorded_at, bumps_aggregate_version FROM photon_events WHERE append_order = ? LIMIT 1',
        [$appendOrder],
    ))->pluck('QUERY PLAN')->implode("\n");

    $appendOrderPlan = collect(DB::select(
        'EXPLAIN SELECT append_order FROM photon_event_write_guards WHERE event_id = ?',
        [$bodyEvent->eventId],
    ))->pluck('QUERY PLAN')->implode("\n");

    $bodyRoutePlan = collect(DB::select(
        'EXPLAIN SELECT route FROM photon_document_views WHERE body_aggregate_id = ?',
        [$bodyAggregateId],
    ))->pluck('QUERY PLAN')->implode("\n");
    $backfillSourcePlan = collect(DB::select(
        'EXPLAIN SELECT outbox.event_id, outbox.append_order, outbox.aggregate_id, outbox.event_type, events.payload '
        .'FROM event_outbox AS outbox '
        .'INNER JOIN photon_events AS events ON events.append_order = outbox.append_order '
        .'WHERE outbox.projector = ? '
        .'AND outbox.event_type IN (?, ?, ?, ?, ?) '
        .'AND outbox.append_order > ? '
        .'ORDER BY outbox.append_order '
        .'LIMIT 1000',
        [
            DocumentProjector::class,
            DocumentCreated::class,
            DocumentMetadataUpdated::class,
            DocumentBodyLinked::class,
            DocumentBodyRebound::class,
            DocumentBodyApplied::class,
            0,
        ],
    ))->pluck('QUERY PLAN')->implode("\n");

    expect($tokenPlan)->toContain('photon_page_read_your_writes_tokens_pkey')
        ->and($tokenPlan)->not->toContain('Seq Scan')
        ->and($documentFallbackPlan)->toContain('photon_page_read_your_writes_document_fallbacks_pkey')
        ->and($documentFallbackPlan)->not->toContain('Seq Scan')
        ->and($barrierPlan)->toContain('photon_event_write_guards_pkey')
        ->and($barrierPlan)->toContain('Index')
        ->and($barrierPlan)->not->toContain('Seq Scan')
        ->and($workerEventPlan)->toContain('Index')
        ->and($workerEventPlan)->not->toContain('Seq Scan')
        ->and($appendOrderPlan)->toContain('photon_event_write_guards_pkey')
        ->and($appendOrderPlan)->not->toContain('Seq Scan')
        ->and($bodyRoutePlan)->toContain('photon_document_views_body_aggregate_id_idx')
        ->and($bodyRoutePlan)->not->toContain('Seq Scan')
        ->and($backfillSourcePlan)->toContain('event_outbox_projector_append_order_idx')
        ->and($backfillSourcePlan)->not->toContain('Seq Scan');
});

it('reapplies the forward token migration on an already-partitioned schema', function (): void {
    $migration = require '/var/pkg/photon-foundation/photon/database/migrations/2026_05_18_000000_create_photon_page_read_your_writes_tokens_table.php';

    expect(Schema::hasTable('photon_page_read_your_writes_tokens'))->toBeTrue();

    $migration->down();
    expect(Schema::hasTable('photon_page_read_your_writes_tokens'))->toBeFalse();

    $migration->up();
    expect(Schema::hasTable('photon_page_read_your_writes_tokens'))->toBeTrue();

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $documentId = (string) Str::uuid7();
    $bodyAggregateId = (string) Str::uuid7();
    $referenceId = (string) Str::uuid7();
    $route = '/ryw-upgrade-'.Str::lower(Str::random(8));
    $created = new DocumentCreated($documentId, 'upgrade-page', [
        'route' => $route,
        'name' => 'Upgrade page',
    ]);

    $store->append($created, Document::TYPE, $documentId, 0);
    $store->append(new DocumentBodyProvisioned('upgrade-page'), DocumentBody::TYPE, $bodyAggregateId, expectedAggregateVersion: null);
    $store->append(new DocumentBodyLinked($referenceId, $bodyAggregateId), Document::TYPE, $documentId, 1);

    $tokenRow = DB::table('photon_page_read_your_writes_tokens')
        ->where('event_id', $created->eventId)
        ->first(['surface', 'target_aggregate_id', 'route']);

    expect($tokenRow)->not->toBeNull()
        ->and($tokenRow->surface ?? null)->toBe(PhotonPageReadYourWritesTargetResolver::DOCUMENT_READ_SURFACE)
        ->and($tokenRow->target_aggregate_id ?? null)->toBe($documentId)
        ->and($tokenRow->route ?? null)->toBe($route);
});

it('rebuilds a representative page backlog without per-event migration chatter', function (): void {
    $tokenMigration = require '/var/pkg/photon-foundation/photon/database/migrations/2026_05_18_000000_create_photon_page_read_your_writes_tokens_table.php';
    $indexMigration = require '/var/pkg/photon-foundation/photon/database/migrations/2026_05_18_000001_add_body_aggregate_id_index_to_photon_document_views.php';
    $fallbackMigration = require '/var/pkg/photon-foundation/photon/database/migrations/2026_05_18_000002_create_photon_page_read_your_writes_document_fallbacks_table.php';

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $sampleBodyToken = null;
    $sampleFinalRoute = null;

    foreach (range(1, 24) as $i) {
        $documentId = (string) Str::uuid7();
        $bodyAggregateId = (string) Str::uuid7();
        $referenceId = (string) Str::uuid7();
        $initialRoute = '/ryw-bulk-'.$i.'-draft';
        $finalRoute = '/ryw-bulk-'.$i.'-live';

        $store->append(new DocumentCreated($documentId, 'bulk-'.$i, [
            'route' => $initialRoute,
            'name' => 'Bulk '.$i,
        ]), Document::TYPE, $documentId, 0);
        $store->append(new DocumentBodyProvisioned('bulk-body-'.$i), DocumentBody::TYPE, $bodyAggregateId, expectedAggregateVersion: null);
        $store->append(new DocumentBodyLinked($referenceId, $bodyAggregateId), Document::TYPE, $documentId, 1);
        $store->append(new DocumentMetadataUpdated($documentId, [
            'route' => $finalRoute,
            'name' => 'Bulk '.$i.' live',
        ]), Document::TYPE, $documentId, 2);

        $bodyToken = (string) Str::uuid7();
        $store->append(
            DocumentBodyApplied::forLocale(
                'en',
                'https://cdn.example.test/crdt-snapshots/ryw-bulk-'.$i.'/snapshot.json',
                4,
                hash('sha256', 'bulk-'.$i),
                eventId: $bodyToken,
            ),
            DocumentBody::TYPE,
            $bodyAggregateId,
            null,
        );

        $sampleBodyToken ??= $bodyToken;
        $sampleFinalRoute ??= $finalRoute;
    }

    $tokenCountBeforeRebuild = DB::table('photon_page_read_your_writes_tokens')->count();

    $fallbackMigration->down();
    $indexMigration->down();
    $tokenMigration->down();

    DB::connection()->flushQueryLog();
    DB::connection()->enableQueryLog();
    $tokenMigration->up();
    $migrationQueries = collect(DB::connection()->getQueryLog())
        ->pluck('query')
        ->filter(fn (string $sql): bool => str_contains($sql, 'photon_page_read_your_writes_tokens')
            || str_contains($sql, 'temp_photon_page_ryw')
            || str_contains($sql, 'event_outbox_projector_append_order_idx'))
        ->values();
    DB::connection()->disableQueryLog();

    $indexMigration->up();
    $fallbackMigration->up();

    $rebuiltToken = DB::table('photon_page_read_your_writes_tokens')
        ->where('event_id', $sampleBodyToken)
        ->first(['surface', 'route']);

    expect(DB::table('photon_page_read_your_writes_tokens')->count())->toBe($tokenCountBeforeRebuild)
        ->and($rebuiltToken)->not->toBeNull()
        ->and($rebuiltToken->surface ?? null)->toBe(PhotonPageReadYourWritesTargetResolver::DOCUMENT_BODY_READ_SURFACE)
        ->and($rebuiltToken->route ?? null)->toBe($sampleFinalRoute)
        ->and($migrationQueries->count())->toBeLessThanOrEqual(16);
});

it('rebuilds legacy body tokens after recreating the token table from history', function (): void {
    $tokenMigration = require '/var/pkg/photon-foundation/photon/database/migrations/2026_05_18_000000_create_photon_page_read_your_writes_tokens_table.php';
    $indexMigration = require '/var/pkg/photon-foundation/photon/database/migrations/2026_05_18_000001_add_body_aggregate_id_index_to_photon_document_views.php';
    $fallbackMigration = require '/var/pkg/photon-foundation/photon/database/migrations/2026_05_18_000002_create_photon_page_read_your_writes_document_fallbacks_table.php';

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $pageAId = (string) Str::uuid7();
    $pageBId = (string) Str::uuid7();
    $bodyAggregateId = (string) Str::uuid7();
    $pageARef = (string) Str::uuid7();
    $pageBRef = (string) Str::uuid7();
    $routeA = '/ryw-legacy-a-'.Str::lower(Str::random(8));
    $routeB = '/ryw-legacy-b-'.Str::lower(Str::random(8));

    $store->append(new DocumentCreated($pageAId, 'legacy-a', [
        'route' => $routeA,
        'name' => 'Legacy A',
    ]), Document::TYPE, $pageAId, 0);
    $store->append(new DocumentCreated($pageBId, 'legacy-b', [
        'route' => $routeB,
        'name' => 'Legacy B',
    ]), Document::TYPE, $pageBId, 0);
    $store->append(new DocumentBodyProvisioned('legacy-shared'), DocumentBody::TYPE, $bodyAggregateId, expectedAggregateVersion: null);
    $store->append(new DocumentBodyLinked($pageARef, $bodyAggregateId), Document::TYPE, $pageAId, 1);

    $legacyToken = (string) Str::uuid7();
    $store->append(
        DocumentBodyApplied::forLocale(
            'en',
            'https://cdn.example.test/crdt-snapshots/ryw-legacy/snapshot.json',
            6,
            hash('sha256', 'legacy'),
            eventId: $legacyToken,
        ),
        DocumentBody::TYPE,
        $bodyAggregateId,
        null,
    );
    $store->append(new DocumentBodyRebound($pageBRef, $bodyAggregateId), Document::TYPE, $pageBId, 1);

    expect(DB::table('photon_page_read_your_writes_tokens')->where('event_id', $legacyToken)->exists())->toBeTrue();

    $fallbackMigration->down();
    $indexMigration->down();
    $tokenMigration->down();

    expect(Schema::hasTable('photon_page_read_your_writes_tokens'))->toBeFalse();

    $tokenMigration->up();
    $indexMigration->up();
    $fallbackMigration->up();

    $resolver = app(PhotonPageReadYourWritesTargetResolver::class);
    $tokenRow = DB::table('photon_page_read_your_writes_tokens')
        ->where('event_id', $legacyToken)
        ->first(['surface', 'target_aggregate_id', 'route']);

    expect($tokenRow)->not->toBeNull()
        ->and($tokenRow->surface ?? null)->toBe(PhotonPageReadYourWritesTargetResolver::DOCUMENT_BODY_READ_SURFACE)
        ->and($tokenRow->target_aggregate_id ?? null)->toBe($bodyAggregateId)
        ->and($tokenRow->route ?? null)->toBe($routeA)
        ->and($resolver->resolve($legacyToken, $routeA))->toBe([
            'id' => $bodyAggregateId,
            'surface' => PhotonPageReadYourWritesTargetResolver::DOCUMENT_BODY_READ_SURFACE,
        ])
        ->and($resolver->resolve($legacyToken, $routeB))->toBeNull();
});
