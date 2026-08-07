<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\AppendContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Operations\Events\OperationCompleted;
use Init\Photon\VersionedState\Operations\Events\OperationFailed;
use Init\Photon\VersionedState\Operations\Events\OperationProgress;
use Init\Photon\VersionedState\Operations\Events\OperationStarted;
use Init\Photon\VersionedState\Operations\Operation;
use Init\Photon\VersionedState\Operations\Reversibility;

final class OperationOrderProbe extends Event
{
    public function __construct(
        public readonly string $step,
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

it('projects started progress and failed terminal lifecycle into the operations table', function (): void {
    $store = app(EventStore::class);
    $operationId = (string) Str::uuid7();
    $startedAt = new DateTimeImmutable('2026-05-14 09:00:00 UTC');
    $completedAt = new DateTimeImmutable('2026-05-14 09:05:00 UTC');

    $started = Operation::start(
        kind: 'bulk.archive-posts',
        parameters: ['reason' => 'sunset'],
        reversibility: Reversibility::StateOnly,
        actor: '{"type":"Admin","id":"7","label":"Casey"}',
        parentOperationId: null,
        startedAt: $startedAt,
    );
    $store->append($started, Operation::TYPE, $operationId, 0, new AppendContext(operationId: $operationId));

    $operation = Operation::reconstitute($store->loadStream(Operation::TYPE, $operationId));
    $progress = $operation->recordProgress([
        'processed' => 7,
        'total' => 10,
        'passed' => 7,
        'failed' => 0,
    ], [], new DateTimeImmutable('2026-05-14 09:03:00 UTC'));
    $store->append($progress, Operation::TYPE, $operationId, $operation->version(), new AppendContext(operationId: $operationId));

    $operation = Operation::reconstitute($store->loadStream(Operation::TYPE, $operationId));
    $failed = $operation->fail('3 records rejected', [], $completedAt);
    $store->append($failed, Operation::TYPE, $operationId, $operation->version(), new AppendContext(operationId: $operationId));

    $row = DB::table('operations')->where('id', $operationId)->first();
    $events = array_map(
        static fn (Event $event): string => $event::class,
        iterator_to_array($store->loadByOperation($operationId)),
    );

    expect($row)->not->toBeNull()
        ->and($row->kind)->toBe('bulk.archive-posts')
        ->and($row->status)->toBe(Operation::STATUS_FAILED)
        ->and($row->failure_message)->toBe('3 records rejected')
        ->and($row->reversibility)->toBe('state_only')
        ->and($row->actor)->toBe('{"type":"Admin","id":"7","label":"Casey"}')
        ->and(json_decode((string) $row->parameters, true, flags: JSON_THROW_ON_ERROR))->toBe(['reason' => 'sunset'])
        ->and(json_decode((string) $row->progress, true, flags: JSON_THROW_ON_ERROR))->toBe([
            'processed' => 7,
            'total' => 10,
            'passed' => 7,
            'failed' => 0,
        ])
        ->and(json_decode((string) $row->progress_detail, true, flags: JSON_THROW_ON_ERROR))->toBe([])
        ->and((string) $row->started_at)->toContain('2026-05-14 09:00:00')
        ->and((string) $row->completed_at)->toContain('2026-05-14 09:05:00')
        ->and($events)->toBe([
            OperationStarted::class,
            OperationProgress::class,
            OperationFailed::class,
        ]);
});

it('projects completed terminal lifecycle into the operations table', function (): void {
    $store = app(EventStore::class);
    $operationId = (string) Str::uuid7();

    $started = Operation::start(
        kind: 'bulk.restore-posts',
        parameters: ['reason' => 'undo'],
        reversibility: Reversibility::StateOnly,
        actor: 'System',
    );
    $store->append($started, Operation::TYPE, $operationId, 0, new AppendContext(operationId: $operationId));

    $operation = Operation::reconstitute($store->loadStream(Operation::TYPE, $operationId));
    $completed = $operation->complete(new DateTimeImmutable('2026-05-14 10:00:00 UTC'));
    $store->append($completed, Operation::TYPE, $operationId, $operation->version(), new AppendContext(operationId: $operationId));

    expect(DB::table('operations')->where('id', $operationId)->value('status'))
        ->toBe(Operation::STATUS_COMPLETED)
        ->and(array_map(
            static fn (Event $event): string => $event::class,
            iterator_to_array($store->loadByOperation($operationId)),
        ))->toBe([
            OperationStarted::class,
            OperationCompleted::class,
        ]);
});

it('projects parent operation ids and non-state-only reversibility values', function (): void {
    $store = app(EventStore::class);
    $parentId = (string) Str::uuid7();
    $childCompensatingId = (string) Str::uuid7();
    $childIrreversibleId = (string) Str::uuid7();

    $parentStarted = Operation::start(
        kind: 'bulk.archive-posts',
        parameters: ['reason' => 'sunset'],
        reversibility: Reversibility::StateOnly,
        actor: 'System',
    );
    $store->append($parentStarted, Operation::TYPE, $parentId, 0, new AppendContext(operationId: $parentId));

    $compensatingStarted = Operation::start(
        kind: 'release.publish-compensation',
        parameters: [
            'release_id' => 'release-7',
            'reversibility_context' => ['compensation_workflow' => 'Tests\\Feature\\ReleaseUnpublishWorkflow'],
        ],
        reversibility: Reversibility::Compensating,
        actor: 'System',
        parentOperationId: $parentId,
    );
    $store->append(
        $compensatingStarted,
        Operation::TYPE,
        $childCompensatingId,
        0,
        new AppendContext(operationId: $childCompensatingId),
    );

    $irreversibleStarted = Operation::start(
        kind: 'bulk.destroy-posts',
        parameters: [
            'reason' => 'cleanup',
            'reversibility_context' => ['reason' => 'No undo contract exists.'],
        ],
        reversibility: Reversibility::Irreversible,
        actor: 'System',
        parentOperationId: $parentId,
    );
    $store->append(
        $irreversibleStarted,
        Operation::TYPE,
        $childIrreversibleId,
        0,
        new AppendContext(operationId: $childIrreversibleId),
    );

    expect(DB::table('operations')->where('id', $childCompensatingId)->first())
        ->not->toBeNull()
        ->and(DB::table('operations')->where('id', $childCompensatingId)->value('parent_operation_id'))->toBe($parentId)
        ->and(DB::table('operations')->where('id', $childCompensatingId)->value('reversibility'))->toBe('compensating')
        ->and(DB::table('operations')->where('id', $childIrreversibleId)->value('parent_operation_id'))->toBe($parentId)
        ->and(DB::table('operations')->where('id', $childIrreversibleId)->value('reversibility'))->toBe('irreversible')
        ->and(array_map(
            static fn (Event $event): string => $event::class,
            iterator_to_array($store->loadByOperation($childCompensatingId)),
        ))->toBe([
            OperationStarted::class,
        ]);
});

it('allows reverting a terminal state-only operation and updates the projection', function (): void {
    $store = app(EventStore::class);
    $operationId = (string) Str::uuid7();

    $started = Operation::start(
        kind: 'bulk.restore-posts',
        parameters: ['reason' => 'undo'],
        reversibility: Reversibility::StateOnly,
        actor: 'System',
    );
    $store->append($started, Operation::TYPE, $operationId, 0, new AppendContext(operationId: $operationId));

    $operation = Operation::reconstitute($store->loadStream(Operation::TYPE, $operationId));
    $completed = $operation->complete(new DateTimeImmutable('2026-05-14 10:00:00 UTC'));
    $store->append($completed, Operation::TYPE, $operationId, $operation->version(), new AppendContext(operationId: $operationId));

    $operation = Operation::reconstitute($store->loadStream(Operation::TYPE, $operationId));
    $reverted = $operation->revert('manual undo', new DateTimeImmutable('2026-05-14 10:05:00 UTC'));
    $store->append($reverted, Operation::TYPE, $operationId, $operation->version(), new AppendContext(operationId: $operationId));

    expect(DB::table('operations')->where('id', $operationId)->value('status'))
        ->toBe(Operation::STATUS_REVERTED);
});

it('rejects invalid lifecycle sequences', function (): void {
    $empty = Operation::reconstitute([]);

    expect(fn () => $empty->recordProgress([
        'processed' => 1,
        'total' => 1,
        'passed' => 1,
        'failed' => 0,
    ]))->toThrow(LogicException::class, 'Operation does not exist.');

    $started = Operation::reconstitute([
        Operation::start(
            kind: 'bulk.publish',
            parameters: [],
            reversibility: Reversibility::Compensating,
            actor: 'System',
        ),
    ]);

    $completed = $started->complete();
    $started->apply($completed);

    expect(fn () => $started->recordProgress([
        'processed' => 2,
        'total' => 2,
        'passed' => 2,
        'failed' => 0,
    ]))->toThrow(LogicException::class, 'already terminal')
        ->and(fn () => $started->fail('second terminal'))->toThrow(LogicException::class, 'already terminal')
        ->and(fn () => $started->revert())->toThrow(LogicException::class, 'Only state-only operations can be reverted.');
});

it('loads operation-grouped events in stable append order when recorded_at collides across aggregates', function (): void {
    $store = app(EventStore::class);
    app(EventTypeRegistry::class)->register(OperationOrderProbe::class);

    $operationId = (string) Str::uuid7();
    $timestamp = new DateTimeImmutable('2026-05-14 12:00:00 UTC');

    $started = new OperationStarted(
        kind: 'bulk.archive-posts',
        parameters: ['reason' => 'sunset'],
        reversibility: Reversibility::StateOnly,
        actor: 'System',
        parentOperationId: null,
        startedAt: $timestamp,
        eventId: '0196d9b4-0000-7000-8000-000000000001',
    );
    $store->append(
        $started,
        Operation::TYPE,
        $operationId,
        0,
        new AppendContext(operationId: $operationId, recordedAt: $timestamp),
    );

    $probeFirst = new OperationOrderProbe('probe-1', '0196d9b4-0000-7000-8000-000000000002');
    $store->append(
        $probeFirst,
        'probe_order',
        'probe-1',
        0,
        new AppendContext(operationId: $operationId, recordedAt: $timestamp),
    );

    $probeSecond = new OperationOrderProbe('probe-2', '0196d9b4-0000-7000-8000-000000000003');
    $store->append(
        $probeSecond,
        'probe_order',
        'probe-2',
        0,
        new AppendContext(operationId: $operationId, recordedAt: $timestamp),
    );

    $progress = new OperationProgress(
        progress: [
            'processed' => 1,
            'total' => 2,
            'passed' => 1,
            'failed' => 0,
        ],
        recordedAt: $timestamp,
        detail: ['source' => ['type' => 'csv']],
        eventId: '0196d9b4-0000-7000-8000-000000000004',
    );
    $store->append(
        $progress,
        Operation::TYPE,
        $operationId,
        1,
        new AppendContext(operationId: $operationId, recordedAt: $timestamp),
    );

    expect(array_map(
        static fn (Event $event): string => $event instanceof OperationOrderProbe ? $event->step : $event::class,
        iterator_to_array($store->loadByOperation($operationId)),
    ))->toBe([
        OperationStarted::class,
        'probe-1',
        'probe-2',
        OperationProgress::class,
    ]);
});
