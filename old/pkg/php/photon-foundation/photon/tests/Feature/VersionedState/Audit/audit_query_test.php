<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\Async\PartitionManager;
use Init\Photon\VersionedState\Audit\AuditActorFilter;
use Init\Photon\VersionedState\Audit\AuditCriteria;
use Init\Photon\VersionedState\Audit\AuditQuery;

uses(RefreshDatabase::class);

function insertAuditEvent(array $overrides = []): string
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
        'effective_at' => $overrides['effective_at'] ?? '2026-05-15 00:00:00.000000',
        'recorded_at' => $overrides['recorded_at'] ?? '2026-05-15 00:00:00.000000',
        'bumps_aggregate_version' => $overrides['bumps_aggregate_version'] ?? true,
    ]);

    return $eventId;
}

beforeEach(function (): void {
    insertAuditEvent([
        'append_order' => 10,
        'aggregate_type' => 'profile',
        'aggregate_id' => 'profile-1',
        'aggregate_version' => 1,
        'event_type' => 'ProfileSaved',
        'release_id' => 'release-1',
        'operation_id' => 'operation-1',
        'correlation_id' => 'correlation-1',
        'recorded_at' => '2026-05-01 10:00:00.000000',
        'metadata' => [
            'actor' => '{"type":"Admin","id":"user-1","label":"Alice Example"}',
        ],
    ]);

    insertAuditEvent([
        'append_order' => 11,
        'aggregate_type' => 'order',
        'aggregate_id' => 'order-9',
        'aggregate_version' => 2,
        'event_type' => 'OrderCorrected',
        'release_id' => null,
        'operation_id' => 'operation-2',
        'correlation_id' => 'correlation-2',
        'recorded_at' => '2026-05-01 10:00:00.000000',
        'metadata' => [
            'actor' => 'Admin:user-2|Casey',
            'is_correction' => true,
            'corrects_event_id' => 'event-previous-2',
        ],
        'bumps_aggregate_version' => false,
    ]);

    insertAuditEvent([
        'append_order' => 12,
        'aggregate_type' => 'settings',
        'aggregate_id' => 'settings-default',
        'aggregate_version' => 3,
        'event_type' => 'SettingsUpdated',
        'operation_id' => 'operation-3',
        'correlation_id' => 'correlation-3',
        'recorded_at' => '2026-05-02 12:00:00.000000',
        'metadata' => [
            'actor' => 'System',
        ],
    ]);

    insertAuditEvent([
        'append_order' => 13,
        'aggregate_type' => 'profile',
        'aggregate_id' => 'profile-legacy',
        'aggregate_version' => 1,
        'event_type' => 'ProfileAuditImported',
        'release_id' => 'release-9',
        'operation_id' => 'operation-9',
        'correlation_id' => 'correlation-9',
        'recorded_at' => '2026-05-03 14:30:00.000000',
        'metadata' => [
            'actor' => 'migration:profile-audits',
            'is_legacy' => true,
            'legacy_source' => 'profile_audits',
        ],
        'bumps_aggregate_version' => false,
    ]);
});

it('returns audit rows in stable append order descending even when timestamps collide', function (): void {
    $rows = app(AuditQuery::class)
        ->search(new AuditCriteria())
        ->get();

    expect($rows->pluck('append_order')->all())->toBe([13, 12, 11, 10]);
});

it('matches mixed actor storage through one caller-facing actor filter', function (string $token, array $expectedAppendOrders): void {
    $rows = app(AuditQuery::class)
        ->search(new AuditCriteria(actor: AuditActorFilter::match(value: $token)))
        ->get();

    expect($rows->pluck('append_order')->all())->toBe($expectedAppendOrders);
})->with([
    'json actor label' => ['Alice', [10]],
    'json actor id' => ['user-1', [10]],
    'workflow actor id' => ['user-2', [11]],
    'system actor' => ['System', [12]],
    'legacy migration actor' => ['profile-audits', [13]],
]);

it('treats system activity as a first-class actor intent, including null and missing actor metadata', function (): void {
    insertAuditEvent([
        'append_order' => 14,
        'aggregate_type' => 'profile',
        'aggregate_id' => 'profile-null-actor',
        'event_type' => 'ProfileRetried',
        'correlation_id' => 'correlation-system',
        'metadata' => [
            'actor' => null,
        ],
    ]);

    insertAuditEvent([
        'append_order' => 15,
        'aggregate_type' => 'profile',
        'aggregate_id' => 'profile-empty-actor',
        'event_type' => 'ProfileRetriedAgain',
        'correlation_id' => 'correlation-system',
        'metadata' => [
            'actor' => '',
        ],
    ]);

    $rows = app(AuditQuery::class)
        ->search(new AuditCriteria(actor: AuditActorFilter::system()))
        ->get();

    expect($rows->pluck('append_order')->all())->toBe([15, 14, 12]);
});

it('filters by aggregate, event type, dates, identifiers, and the legacy flag', function (): void {
    $rows = app(AuditQuery::class)
        ->search(new AuditCriteria(
            aggregateType: 'profile',
            aggregateId: 'profile-legacy',
            eventType: 'ProfileAuditImported',
            recordedFrom: new DateTimeImmutable('2026-05-03T00:00:00Z'),
            recordedUntil: new DateTimeImmutable('2026-05-03T23:59:59Z'),
            releaseId: 'release-9',
            operationId: 'operation-9',
            correlationId: 'correlation-9',
            isLegacyImported: true,
        ))
        ->get();

    expect($rows)->toHaveCount(1)
        ->and($rows->first()?->append_order)->toBe(13)
        ->and($rows->first()?->is_legacy_imported_flag)->toBeTrue()
        ->and($rows->first()?->actor_display)->toBe('migration:profile-audits');
});

it('filters corrections and broad free-text search through the same query entry point', function (): void {
    $corrections = app(AuditQuery::class)
        ->search(new AuditCriteria(isCorrection: true))
        ->get();

    $searchResults = app(AuditQuery::class)
        ->search(new AuditCriteria(text: 'correlation-1'))
        ->get();

    expect($corrections->pluck('append_order')->all())->toBe([11])
        ->and($corrections->first()?->is_correction_flag)->toBeTrue()
        ->and($searchResults->pluck('append_order')->all())->toBe([10]);
});

it('inspects causation parents, children, and the full correlation tree across command boundaries', function (): void {
    $rootId = insertAuditEvent([
        'append_order' => 20,
        'event_id' => 'event-root-20',
        'aggregate_id' => 'profile-20',
        'event_type' => 'ProfileCreated',
        'correlation_id' => 'correlation-20',
        'metadata' => [
            'actor' => 'System',
            'command_id' => 'command-20-A',
            'causation_id' => null,
        ],
    ]);
    $childId = insertAuditEvent([
        'append_order' => 21,
        'event_id' => 'event-child-21',
        'aggregate_id' => 'profile-20',
        'aggregate_version' => 2,
        'event_type' => 'ProfileSaved',
        'correlation_id' => 'correlation-20',
        'metadata' => [
            'actor' => 'System',
            'command_id' => 'command-20-B',
            'causation_id' => $rootId,
        ],
    ]);
    $grandchildId = insertAuditEvent([
        'append_order' => 22,
        'event_id' => 'event-grandchild-22',
        'aggregate_id' => 'profile-20',
        'aggregate_version' => 3,
        'event_type' => 'ProfilePublished',
        'correlation_id' => 'correlation-20',
        'metadata' => [
            'actor' => 'System',
            'command_id' => 'command-20-B',
            'causation_id' => $childId,
        ],
    ]);
    insertAuditEvent([
        'append_order' => 23,
        'event_id' => 'event-sibling-23',
        'aggregate_id' => 'profile-20',
        'aggregate_version' => 4,
        'event_type' => 'ProfileSnapshotGenerated',
        'correlation_id' => 'correlation-20',
        'metadata' => [
            'actor' => 'System',
            'command_id' => 'command-20-C',
            'causation_id' => $rootId,
        ],
    ]);
    insertAuditEvent([
        'append_order' => 24,
        'event_id' => 'event-orphan-24',
        'aggregate_id' => 'profile-20',
        'aggregate_version' => 5,
        'event_type' => 'ProfileAuditImported',
        'correlation_id' => 'correlation-20',
        'metadata' => [
            'actor' => 'migration:profile-audits',
            'command_id' => 'command-20-D',
            'causation_id' => 'missing-event-24',
        ],
    ]);

    $inspection = app(AuditQuery::class)->inspect($childId);

    expect($inspection['selected']->event_id)->toBe($childId)
        ->and($inspection['selected']->command_id)->toBe('command-20-B')
        ->and($inspection['selected']->causation_id)->toBe($rootId)
        ->and($inspection['parent']?->event_id)->toBe($rootId)
        ->and(array_map(fn ($entry) => (string) $entry->event_id, $inspection['children']))->toBe([$grandchildId])
        ->and($inspection['correlation']['id'])->toBe('correlation-20')
        ->and($inspection['correlation']['count'])->toBe(5)
        ->and($inspection['correlation']['roots'][0]['event']->event_id)->toBe($rootId)
        ->and($inspection['correlation']['roots'][0]['children'][0]['event']->event_id)->toBe($childId)
        ->and($inspection['correlation']['roots'][0]['children'][0]['children'][0]['event']->event_id)->toBe($grandchildId)
        ->and($inspection['correlation']['roots'][1]['event']->event_id)->toBe('event-orphan-24')
        ->and($inspection['correlation']['roots'][1]['missing_causation_id'])->toBe('missing-event-24');
});

it('builds a correlation tree directly from correlation id without requiring a preloaded selected event', function (): void {
    insertAuditEvent([
        'append_order' => 30,
        'event_id' => 'event-correlation-root',
        'aggregate_id' => 'profile-30',
        'event_type' => 'ProfileCreated',
        'correlation_id' => 'correlation-direct',
        'metadata' => [
            'actor' => 'System',
            'causation_id' => null,
        ],
    ]);
    insertAuditEvent([
        'append_order' => 31,
        'event_id' => 'event-correlation-child',
        'aggregate_id' => 'profile-30',
        'aggregate_version' => 2,
        'event_type' => 'ProfilePublished',
        'correlation_id' => 'correlation-direct',
        'metadata' => [
            'actor' => 'System',
            'causation_id' => 'event-correlation-root',
        ],
    ]);

    $correlation = app(AuditQuery::class)->inspectCorrelation('correlation-direct', 'event-correlation-child');

    expect($correlation['id'])->toBe('correlation-direct')
        ->and($correlation['count'])->toBe(2)
        ->and($correlation['selected']?->event_id)->toBe('event-correlation-child')
        ->and($correlation['roots'][0]['event']->event_id)->toBe('event-correlation-root')
        ->and($correlation['roots'][0]['children'][0]['event']->event_id)->toBe('event-correlation-child')
        ->and($correlation['roots'][0]['children'][0]['is_selected'])->toBeTrue();
});

it('returns explicit empty states when inspected events have no correlation id or children', function (): void {
    $eventId = insertAuditEvent([
        'append_order' => 30,
        'event_id' => 'event-no-correlation-30',
        'aggregate_id' => 'profile-30',
        'event_type' => 'ProfileSaved',
        'correlation_id' => null,
        'metadata' => [
            'actor' => 'System',
            'command_id' => 'command-30',
            'causation_id' => '',
        ],
    ]);

    $inspection = app(AuditQuery::class)->inspect($eventId);

    expect($inspection['selected']->command_id)->toBe('command-30')
        ->and($inspection['selected']->causation_id)->toBeNull()
        ->and($inspection['parent'])->toBeNull()
        ->and($inspection['parent_missing'])->toBeFalse()
        ->and($inspection['children'])->toBe([])
        ->and($inspection['correlation']['id'])->toBeNull()
        ->and($inspection['correlation']['count'])->toBe(0)
        ->and($inspection['correlation']['roots'])->toBe([]);
});

it('pages forward through live and archived audit rows with opaque append-order cursors', function (): void {
    $root = storage_path('framework/testing/photon-audit-cursors');
    config()->set('filesystems.disks.partition-archive', [
        'driver' => 'local',
        'root' => $root,
    ]);
    config()->set('photon.versioned_state.partitions.archive_after_years', 1);
    config()->set('photon.versioned_state.partitions.purge_after_years', 10);
    config()->set('photon.versioned_state.partitions.archive_storage.disk', 'partition-archive');
    config()->set('photon.versioned_state.partitions.archive_storage.prefix', 'photon-events/monthly');

    insertAuditEvent([
        'append_order' => 40,
        'event_id' => 'cursor-archived-40',
        'correlation_id' => 'cursor-correlation',
        'aggregate_id' => 'cursor-aggregate',
        'recorded_at' => '2020-02-14 10:00:00.000000',
        'effective_at' => '2020-02-14 10:00:00.000000',
    ]);
    insertAuditEvent([
        'append_order' => 41,
        'event_id' => 'cursor-archived-41',
        'correlation_id' => 'cursor-correlation',
        'aggregate_id' => 'cursor-aggregate',
        'aggregate_version' => 2,
        'recorded_at' => '2020-02-14 10:05:00.000000',
        'effective_at' => '2020-02-14 10:05:00.000000',
    ]);

    app(PartitionManager::class)->rotate();

    insertAuditEvent([
        'append_order' => 42,
        'event_id' => 'cursor-live-42',
        'correlation_id' => 'cursor-correlation',
        'aggregate_id' => 'cursor-aggregate',
        'aggregate_version' => 3,
        'recorded_at' => '2026-05-15 10:00:00.000000',
    ]);
    insertAuditEvent([
        'append_order' => 43,
        'event_id' => 'cursor-live-43',
        'correlation_id' => 'cursor-correlation',
        'aggregate_id' => 'cursor-aggregate',
        'aggregate_version' => 4,
        'recorded_at' => '2026-05-15 10:05:00.000000',
    ]);

    $firstPage = app(AuditQuery::class)
        ->search(new AuditCriteria(correlationId: 'cursor-correlation'))
        ->limit(2);

    expect($firstPage->get()->pluck('event_id')->all())->toBe(['cursor-live-43', 'cursor-live-42'])
        ->and($firstPage->nextCursor())->toBeString();

    $secondPage = app(AuditQuery::class)
        ->search(new AuditCriteria(correlationId: 'cursor-correlation'))
        ->limit(2)
        ->after((string) $firstPage->nextCursor());

    expect($secondPage->get()->pluck('event_id')->all())->toBe(['cursor-archived-41', 'cursor-archived-40'])
        ->and($secondPage->nextCursor())->toBeNull();
});

it('invalidates opaque audit cursors when filters change', function (): void {
    $firstPage = app(AuditQuery::class)
        ->search(new AuditCriteria())
        ->limit(1);

    $firstPage->get();

    expect(fn () => app(AuditQuery::class)
        ->search(new AuditCriteria(correlationId: 'correlation-2'))
        ->limit(1)
        ->after((string) $firstPage->nextCursor()))
        ->toThrow(\InvalidArgumentException::class, 'Audit cursor does not match');
});
