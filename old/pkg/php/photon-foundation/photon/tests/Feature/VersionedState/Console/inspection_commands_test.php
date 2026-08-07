<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\AggregateRegistry;
use Init\Photon\VersionedState\CorrectionEvent;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Inspection\InspectableAggregateState;
use Init\Photon\VersionedState\Sagas\SagaLifecycleStore;
use Init\Photon\VersionedState\SnapshotCapable;
use Init\Photon\VersionedState\SnapshotStore;

uses(RefreshDatabase::class);

final class ConsoleProbeCreated extends Event
{
    public function __construct(
        public readonly string $title,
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

final class ConsoleProbeRetitled extends Event
{
    public function __construct(
        public readonly string $title,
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

final class ConsoleProbeTitleCorrected extends CorrectionEvent
{
    public function __construct(
        public readonly string $title,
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

final class ConsoleProbeAggregate extends Aggregate implements InspectableAggregateState, SnapshotCapable
{
    public const TYPE = 'console_probe';

    public static int $appliedEvents = 0;

    private bool $exists = false;

    private string $title = '';

    protected function applyConsoleProbeCreated(ConsoleProbeCreated $event): void
    {
        self::$appliedEvents++;
        $this->exists = true;
        $this->title = $event->title;
    }

    protected function applyConsoleProbeRetitled(ConsoleProbeRetitled $event): void
    {
        self::$appliedEvents++;
        $this->title = $event->title;
    }

    protected function applyConsoleProbeTitleCorrected(ConsoleProbeTitleCorrected $event): void
    {
        self::$appliedEvents++;
        $this->title = $event->title;
    }

    public function toInspectionState(): array
    {
        return [
            'exists' => $this->exists,
            'title' => $this->title,
        ];
    }

    public function toSnapshotPayload(): array
    {
        return [
            'exists' => $this->exists,
            'title' => $this->title,
            'version' => $this->version(),
        ];
    }

    public static function fromSnapshotPayload(array $payload, int $schemaVersion): static
    {
        $aggregate = new static;
        $aggregate->exists = (bool) ($payload['exists'] ?? false);
        $aggregate->title = (string) ($payload['title'] ?? '');
        $aggregate->version = (int) ($payload['version'] ?? 0);

        return $aggregate;
    }

    public static function snapshotSchemaVersion(): int
    {
        return 1;
    }
}

final class ConsoleProbeSagaWorkflow {}

beforeEach(function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', true);
    config()->set('filesystems.disks.partition-archive', [
        'driver' => 'local',
        'root' => sys_get_temp_dir().'/photon-console-inspection-archives-'.bin2hex(random_bytes(5)),
    ]);
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');
    app(EventTypeRegistry::class)->register(ConsoleProbeCreated::class);
    app(EventTypeRegistry::class)->register(ConsoleProbeRetitled::class);
    app(EventTypeRegistry::class)->register(ConsoleProbeTitleCorrected::class);
    app(AggregateRegistry::class)->register(ConsoleProbeAggregate::TYPE, ConsoleProbeAggregate::class);
    ConsoleProbeAggregate::$appliedEvents = 0;
});

function insertConsoleAuditEvent(array $overrides = []): string
{
    $eventId = $overrides['event_id'] ?? sprintf(
        '00000000-0000-7000-8000-%012d',
        (int) ($overrides['append_order'] ?? 1),
    );

    $metadata = array_merge([
        'parent_event_id' => null,
        'correlation_id' => $overrides['correlation_id'] ?? null,
        'is_correction' => false,
        'is_internal' => false,
        'legacy_source' => null,
        'imported_at' => null,
        'original_record_id' => null,
        'is_legacy' => false,
        'corrects_event_id' => null,
        'restored_from' => null,
        'command_id' => null,
        'causation_id' => null,
        'actor' => 'System',
        'inverse_events' => [],
    ], $overrides['metadata'] ?? []);

    DB::table('photon_events')->insert([
        'event_id' => $eventId,
        'append_order' => $overrides['append_order'] ?? 1,
        'aggregate_type' => $overrides['aggregate_type'] ?? 'profile',
        'aggregate_id' => $overrides['aggregate_id'] ?? 'aggregate-1',
        'aggregate_version' => $overrides['aggregate_version'] ?? 1,
        'event_type' => $overrides['event_type'] ?? 'ExampleEvent',
        'schema_version' => $overrides['schema_version'] ?? 1,
        'payload' => json_encode($overrides['payload'] ?? ['ok' => true], JSON_THROW_ON_ERROR),
        'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'parent_event_id' => $overrides['parent_event_id'] ?? null,
        'release_id' => $overrides['release_id'] ?? null,
        'operation_id' => $overrides['operation_id'] ?? null,
        'correlation_id' => $overrides['correlation_id'] ?? null,
        'effective_at' => $overrides['effective_at'] ?? '2026-05-16 00:00:00.000000',
        'recorded_at' => $overrides['recorded_at'] ?? '2026-05-16 00:00:00.000000',
        'bumps_aggregate_version' => $overrides['bumps_aggregate_version'] ?? true,
    ]);

    return $eventId;
}

function insertConsoleSagaRow(array $overrides = []): void
{
    DB::table('photon_saga_starts')->insert([
        'event_id' => $overrides['event_id'] ?? 'event-saga-1',
        'event_type' => $overrides['event_type'] ?? 'ExampleEvent',
        'aggregate_type' => $overrides['aggregate_type'] ?? 'orders',
        'aggregate_id' => $overrides['aggregate_id'] ?? 'order-1',
        'aggregate_version' => $overrides['aggregate_version'] ?? 1,
        'workflow_class' => $overrides['workflow_class'] ?? ConsoleProbeSagaWorkflow::class,
        'status' => $overrides['status'] ?? SagaLifecycleStore::STATUS_STARTED,
        'failure_message' => $overrides['failure_message'] ?? null,
        'retry_count' => $overrides['retry_count'] ?? 0,
        'last_attempted_at' => $overrides['last_attempted_at'] ?? '2026-05-16 00:05:00.000000',
        'started_at' => $overrides['started_at'] ?? '2026-05-16 00:01:00.000000',
        'terminal_at' => $overrides['terminal_at'] ?? null,
        'started_workflow_id' => $overrides['started_workflow_id'] ?? 'wf-1',
        'started_run_id' => $overrides['started_run_id'] ?? 'run-1',
        'task_queue' => $overrides['task_queue'] ?? 'photon-sagas',
        'created_at' => $overrides['created_at'] ?? '2026-05-16 00:00:00.000000',
        'updated_at' => $overrides['updated_at'] ?? '2026-05-16 00:05:00.000000',
    ]);
}

function appendConsoleProbeEvent(string $aggregateId, Event $event, ?int $expectedVersion, ?AppendContext $context = null): void
{
    app(EventStore::class)->append($event, ConsoleProbeAggregate::TYPE, $aggregateId, $expectedVersion, $context);
}

function photonEventQueryCount(callable $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    return count(array_filter($queries, static function (array $query): bool {
        $sql = strtolower((string) ($query['query'] ?? ''));

        return str_contains($sql, 'photon_events');
    }));
}

it('shows event details and the correlation tree in human and json modes', function (): void {
    $rootId = insertConsoleAuditEvent([
        'append_order' => 10,
        'event_id' => 'event-root-10',
        'event_type' => 'ExampleRoot',
        'correlation_id' => 'corr-event-show',
        'metadata' => [
            'command_id' => 'command-root',
            'causation_id' => null,
            'actor' => 'Admin:user-1|Ada',
        ],
    ]);
    insertConsoleAuditEvent([
        'append_order' => 11,
        'event_id' => 'event-child-11',
        'event_type' => 'ExampleChild',
        'correlation_id' => 'corr-event-show',
        'aggregate_version' => 2,
        'metadata' => [
            'command_id' => 'command-child',
            'causation_id' => $rootId,
            'actor' => 'Admin:user-1|Ada',
        ],
    ]);

    $this->artisan('photon:event:show', [
        'eventId' => 'event-child-11',
    ])->expectsOutputToContain('Parent: ExampleRoot#event-root-10')
        ->expectsOutputToContain('[cmd command-root]')
        ->expectsOutputToContain('ExampleChild#event-child-11')
        ->assertSuccessful();

    $exit = null;
    $queryCount = photonEventQueryCount(function () use (&$exit): void {
        $exit = Artisan::call('photon:event:show', [
            'eventId' => 'event-child-11',
            '--json' => true,
        ]);
    });
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['selected']['event_id'])->toBe('event-child-11')
        ->and($payload['parent']['event_id'])->toBe('event-root-10')
        ->and($payload['correlation']['count'])->toBe(2)
        ->and($payload['correlation']['roots'][0]['event']['event_id'])->toBe('event-root-10')
        ->and($queryCount)->toBe(3);
});

it('shows aggregate state and append ordered history in human and json modes', function (): void {
    $aggregateId = 'probe-aggregate-1';
    $created = new ConsoleProbeCreated(
        'Draft title',
        'event-probe-created',
        new EventMetadata(correlationId: 'corr-aggregate'),
    );
    $retitled = new ConsoleProbeRetitled(
        'Wrong title',
        'event-probe-retitled',
        new EventMetadata(correlationId: 'corr-aggregate'),
    );
    $corrected = new ConsoleProbeTitleCorrected(
        'Correct title',
        'event-probe-corrected',
        new EventMetadata(
            correlationId: 'corr-aggregate',
            isCorrection: true,
            correctsEventId: 'event-probe-retitled',
        ),
    );

    appendConsoleProbeEvent($aggregateId, $created, 0);
    appendConsoleProbeEvent($aggregateId, $retitled, 1);
    appendConsoleProbeEvent($aggregateId, $corrected, 2);

    $this->artisan('photon:aggregate:show', [
        'aggregateType' => ConsoleProbeAggregate::TYPE,
        'aggregateId' => $aggregateId,
    ])->expectsOutputToContain('Aggregate console_probe:probe-aggregate-1')
        ->expectsOutputToContain('Correct title')
        ->expectsOutputToContain('[non-bumping]')
        ->assertSuccessful();

    $exit = null;
    $queryCount = photonEventQueryCount(function () use ($aggregateId, &$exit): void {
        $exit = Artisan::call('photon:aggregate:show', [
            'aggregateType' => ConsoleProbeAggregate::TYPE,
            'aggregateId' => $aggregateId,
            '--json' => true,
        ]);
    });
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['version'])->toBe(2)
        ->and($payload['state']['title'])->toBe('Correct title')
        ->and($payload['history'])->toHaveCount(3)
        ->and($payload['history'][2]['bumps_aggregate_version'])->toBeFalse()
        ->and($queryCount)->toBe(1);
});

it('shows correlation events and linked sagas in human and json modes', function (): void {
    insertConsoleAuditEvent([
        'append_order' => 20,
        'event_id' => 'event-correlation-root',
        'event_type' => 'OrderPlaced',
        'correlation_id' => 'corr-correlation-show',
        'metadata' => [
            'command_id' => 'command-alpha',
            'causation_id' => null,
        ],
    ]);
    insertConsoleAuditEvent([
        'append_order' => 21,
        'event_id' => 'event-correlation-child',
        'event_type' => 'OrderCharged',
        'correlation_id' => 'corr-correlation-show',
        'aggregate_version' => 2,
        'metadata' => [
            'command_id' => 'command-beta',
            'causation_id' => 'event-correlation-root',
        ],
    ]);
    insertConsoleSagaRow([
        'event_id' => 'event-correlation-root',
        'event_type' => 'OrderPlaced',
        'workflow_class' => ConsoleProbeSagaWorkflow::class,
        'status' => SagaLifecycleStore::STATUS_RETRYING,
        'retry_count' => 2,
        'failure_message' => 'transient downstream error',
    ]);

    $this->artisan('photon:correlation:show', [
        'correlationId' => 'corr-correlation-show',
    ])->expectsOutputToContain('Correlation corr-correlation-show')
        ->expectsOutputToContain('Sagas:')
        ->expectsOutputToContain('[cmd command-alpha]')
        ->assertSuccessful();

    $exit = null;
    $queryCount = photonEventQueryCount(function () use (&$exit): void {
        $exit = Artisan::call('photon:correlation:show', [
            'correlationId' => 'corr-correlation-show',
            '--json' => true,
        ]);
    });
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['count'])->toBe(2)
        ->and($payload['sagas'])->toHaveCount(1)
        ->and($payload['sagas'][0]['status'])->toBe(SagaLifecycleStore::STATUS_RETRYING)
        ->and($payload['sagas'][0]['correlation_id'])->toBe('corr-correlation-show')
        ->and($queryCount)->toBe(1);
});

it('shows saga state and strict key validation', function (): void {
    insertConsoleAuditEvent([
        'append_order' => 30,
        'event_id' => 'event-saga-root',
        'event_type' => 'ReleaseRequested',
        'correlation_id' => 'corr-saga-show',
        'metadata' => [
            'command_id' => 'command-saga',
            'causation_id' => null,
        ],
    ]);
    insertConsoleSagaRow([
        'event_id' => 'event-saga-root',
        'event_type' => 'ReleaseRequested',
        'workflow_class' => ConsoleProbeSagaWorkflow::class,
        'status' => SagaLifecycleStore::STATUS_COMPLETED,
        'terminal_at' => '2026-05-16 00:09:00.000000',
    ]);

    $sagaKey = 'event-saga-root::'.ConsoleProbeSagaWorkflow::class;

    $this->artisan('photon:saga:show', [
        'sagaKey' => $sagaKey,
    ])->expectsOutputToContain($sagaKey)
        ->expectsOutputToContain('Request events:')
        ->expectsOutputToContain('Status: completed')
        ->assertSuccessful();

    $exit = Artisan::call('photon:saga:show', [
        'sagaKey' => $sagaKey,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['workflow_class'])->toBe(ConsoleProbeSagaWorkflow::class)
        ->and($payload['start_event']['event_id'])->toBe('event-saga-root')
        ->and($payload['correlation']['id'])->toBe('corr-saga-show');

    $badExit = Artisan::call('photon:saga:show', [
        'sagaKey' => 'bad-key',
        '--json' => true,
    ]);
    $badPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($badExit)->toBe(1)
        ->and($badPayload['error'])->toContain('<event-id>::<workflow-class>');
});

it('shows correction lineage and surfaces missing target gaps', function (): void {
    insertConsoleAuditEvent([
        'append_order' => 40,
        'event_id' => 'event-correction-root',
        'event_type' => 'TitleSet',
        'aggregate_type' => 'publication',
        'aggregate_id' => 'publication-1',
        'metadata' => [
            'command_id' => 'command-correction-root',
        ],
    ]);
    insertConsoleAuditEvent([
        'append_order' => 41,
        'event_id' => 'event-correction-1',
        'event_type' => 'TitleCorrected',
        'aggregate_type' => 'publication',
        'aggregate_id' => 'publication-1',
        'aggregate_version' => 1,
        'bumps_aggregate_version' => false,
        'metadata' => [
            'command_id' => 'command-correction-1',
            'is_correction' => true,
            'corrects_event_id' => 'event-correction-root',
        ],
    ]);
    insertConsoleAuditEvent([
        'append_order' => 42,
        'event_id' => 'event-correction-gap',
        'event_type' => 'TitleCorrectedAgain',
        'aggregate_type' => 'publication',
        'aggregate_id' => 'publication-2',
        'aggregate_version' => 7,
        'bumps_aggregate_version' => false,
        'metadata' => [
            'command_id' => 'command-correction-gap',
            'is_correction' => true,
            'corrects_event_id' => 'missing-event-42',
        ],
    ]);

    $this->artisan('photon:correction:chain', [
        'eventId' => 'event-correction-1',
    ])->expectsOutputToContain('Lineage order:')
        ->expectsOutputToContain('anchor TitleSet#event-correction-root')
        ->expectsOutputToContain('selected')
        ->assertSuccessful();

    $exit = Artisan::call('photon:correction:chain', [
        'eventId' => 'event-correction-gap',
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['anchor'])->toBeNull()
        ->and($payload['lineage'][0]['kind'])->toBe('gap')
        ->and($payload['lineage'][0]['missing_event_id'])->toBe('missing-event-42');
});

it('fails explicitly for unsupported aggregate inspection and unknown correlations', function (): void {
    $aggregateExit = Artisan::call('photon:aggregate:show', [
        'aggregateType' => 'missing_type',
        'aggregateId' => 'whatever',
        '--json' => true,
    ]);
    $aggregatePayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($aggregateExit)->toBe(1)
        ->and($aggregatePayload['error'])->toContain('not registered for inspection');

    $correlationExit = Artisan::call('photon:correlation:show', [
        'correlationId' => 'missing-correlation',
        '--json' => true,
    ]);
    $correlationPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($correlationExit)->toBe(1)
        ->and($correlationPayload['error'])->toContain('Unknown correlation');
});

it('denies inspection commands unless the console audit policy is enabled', function (): void {
    config()->set('photon.versioned_state.audit.console_export_enabled', false);

    $commands = [
        ['name' => 'photon:event:show', 'arguments' => ['eventId' => 'event-1', '--json' => true]],
        ['name' => 'photon:aggregate:show', 'arguments' => ['aggregateType' => ConsoleProbeAggregate::TYPE, 'aggregateId' => 'aggregate-1', '--json' => true]],
        ['name' => 'photon:saga:show', 'arguments' => ['sagaKey' => 'event-1::'.ConsoleProbeSagaWorkflow::class, '--json' => true]],
        ['name' => 'photon:correlation:show', 'arguments' => ['correlationId' => 'corr-1', '--json' => true]],
        ['name' => 'photon:correction:chain', 'arguments' => ['eventId' => 'event-1', '--json' => true]],
    ];

    foreach ($commands as $command) {
        $exit = Artisan::call($command['name'], $command['arguments']);
        $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        expect($exit)->toBe(1)
            ->and($payload['error'])->toContain('denied in console context');
    }
});

it('resolves direct children even when the selected event has no correlation id', function (): void {
    insertConsoleAuditEvent([
        'append_order' => 60,
        'event_id' => 'event-no-correlation-root',
        'event_type' => 'InternalRoot',
        'correlation_id' => null,
        'metadata' => [
            'command_id' => 'command-null-correlation',
            'causation_id' => null,
        ],
    ]);
    insertConsoleAuditEvent([
        'append_order' => 61,
        'event_id' => 'event-no-correlation-child',
        'event_type' => 'InternalChild',
        'correlation_id' => null,
        'aggregate_version' => 2,
        'metadata' => [
            'command_id' => 'command-null-child',
            'causation_id' => 'event-no-correlation-root',
        ],
    ]);
    insertConsoleAuditEvent([
        'append_order' => 62,
        'event_id' => 'event-no-correlation-other',
        'event_type' => 'Unrelated',
        'correlation_id' => 'corr-other',
        'aggregate_version' => 3,
        'metadata' => [
            'command_id' => 'command-other',
            'causation_id' => 'other-root',
        ],
    ]);

    $exit = Artisan::call('photon:event:show', [
        'eventId' => 'event-no-correlation-root',
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['correlation']['count'])->toBe(0)
        ->and($payload['children'])->toHaveCount(1)
        ->and($payload['children'][0]['event_id'])->toBe('event-no-correlation-child');
});

it('shows archived event, correlation, and correction inspection data', function (): void {
    insertConsoleAuditEvent([
        'append_order' => 70,
        'event_id' => 'event-archived-root',
        'event_type' => 'TitleSet',
        'aggregate_type' => 'publication',
        'aggregate_id' => 'publication-archived',
        'correlation_id' => 'corr-archived-console',
        'metadata' => [
            'command_id' => 'command-archive-root',
            'causation_id' => null,
        ],
        'effective_at' => '2020-02-14 10:00:00.000000',
        'recorded_at' => '2020-02-14 10:00:00.000000',
    ]);
    insertConsoleAuditEvent([
        'append_order' => 71,
        'event_id' => 'event-archived-correction',
        'event_type' => 'TitleCorrected',
        'aggregate_type' => 'publication',
        'aggregate_id' => 'publication-archived',
        'aggregate_version' => 1,
        'correlation_id' => 'corr-archived-console',
        'metadata' => [
            'command_id' => 'command-archive-correction',
            'causation_id' => 'event-archived-root',
            'is_correction' => true,
            'corrects_event_id' => 'event-archived-root',
        ],
        'bumps_aggregate_version' => false,
        'effective_at' => '2020-02-14 10:05:00.000000',
        'recorded_at' => '2020-02-14 10:05:00.000000',
    ]);
    insertConsoleSagaRow([
        'event_id' => 'event-archived-root',
        'event_type' => 'TitleSet',
        'workflow_class' => ConsoleProbeSagaWorkflow::class,
        'status' => SagaLifecycleStore::STATUS_COMPLETED,
    ]);

    app(PartitionManager::class)->rotate();

    $eventExit = Artisan::call('photon:event:show', [
        'eventId' => 'event-archived-correction',
        '--json' => true,
    ]);
    $eventPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($eventExit)->toBe(0)
        ->and($eventPayload['parent']['event_id'])->toBe('event-archived-root')
        ->and($eventPayload['correlation']['count'])->toBe(2);

    $correlationExit = Artisan::call('photon:correlation:show', [
        'correlationId' => 'corr-archived-console',
        '--json' => true,
    ]);
    $correlationPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($correlationExit)->toBe(0)
        ->and($correlationPayload['count'])->toBe(2)
        ->and($correlationPayload['sagas'])->toHaveCount(1)
        ->and($correlationPayload['sagas'][0]['start_event_missing'])->toBeFalse();

    $correctionExit = Artisan::call('photon:correction:chain', [
        'eventId' => 'event-archived-correction',
        '--json' => true,
    ]);
    $correctionPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($correctionExit)->toBe(0)
        ->and($correctionPayload['anchor']['event_id'])->toBe('event-archived-root')
        ->and($correctionPayload['lineage'][1]['event']['event_id'])->toBe('event-archived-correction');
});

it('shows archived aggregate state and history without a snapshot', function (): void {
    $aggregateId = 'probe-aggregate-archived';

    appendConsoleProbeEvent(
        $aggregateId,
        new ConsoleProbeCreated('Archived draft', 'event-archived-created'),
        0,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2020-02-14 10:00:00 UTC'),
            recordedAt: new DateTimeImmutable('2020-02-14 10:00:00 UTC'),
        ),
    );
    appendConsoleProbeEvent(
        $aggregateId,
        new ConsoleProbeRetitled('Archived final', 'event-archived-retitled'),
        1,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2020-02-14 10:05:00 UTC'),
            recordedAt: new DateTimeImmutable('2020-02-14 10:05:00 UTC'),
        ),
    );

    app(PartitionManager::class)->rotate();

    ConsoleProbeAggregate::$appliedEvents = 0;
    $exit = Artisan::call('photon:aggregate:show', [
        'aggregateType' => ConsoleProbeAggregate::TYPE,
        'aggregateId' => $aggregateId,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['version'])->toBe(2)
        ->and($payload['state']['title'])->toBe('Archived final')
        ->and($payload['history'])->toHaveCount(2)
        ->and(ConsoleProbeAggregate::$appliedEvents)->toBe(2);
});

it('reuses a usable snapshot when aggregate history spans archived and live rows', function (): void {
    $aggregateId = 'probe-aggregate-snapshot';
    $liveNow = new DateTimeImmutable('now', new DateTimeZone('UTC'));

    appendConsoleProbeEvent(
        $aggregateId,
        new ConsoleProbeCreated('Archived v1', 'event-snapshot-created'),
        0,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2020-02-14 10:00:00 UTC'),
            recordedAt: new DateTimeImmutable('2020-02-14 10:00:00 UTC'),
        ),
    );
    appendConsoleProbeEvent(
        $aggregateId,
        new ConsoleProbeRetitled('Archived v2', 'event-snapshot-retitled'),
        1,
        new AppendContext(
            effectiveAt: new DateTimeImmutable('2020-02-14 10:05:00 UTC'),
            recordedAt: new DateTimeImmutable('2020-02-14 10:05:00 UTC'),
        ),
    );

    app(SnapshotStore::class)->save(
        ConsoleProbeAggregate::TYPE,
        $aggregateId,
        atAggregateVersion: 2,
        payload: [
            'exists' => true,
            'title' => 'Archived v2',
            'version' => 2,
        ],
        schemaVersion: 1,
    );

    appendConsoleProbeEvent(
        $aggregateId,
        new ConsoleProbeRetitled('Live v3', 'event-snapshot-live'),
        2,
        new AppendContext(
            effectiveAt: $liveNow->modify('-5 minutes'),
            recordedAt: $liveNow->modify('-5 minutes'),
        ),
    );

    app(PartitionManager::class)->rotate();

    ConsoleProbeAggregate::$appliedEvents = 0;
    $exit = Artisan::call('photon:aggregate:show', [
        'aggregateType' => ConsoleProbeAggregate::TYPE,
        'aggregateId' => $aggregateId,
        '--json' => true,
    ]);
    $payload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($exit)->toBe(0)
        ->and($payload['version'])->toBe(3)
        ->and($payload['state']['title'])->toBe('Live v3')
        ->and($payload['history'])->toHaveCount(3)
        ->and(ConsoleProbeAggregate::$appliedEvents)->toBe(1);
});
