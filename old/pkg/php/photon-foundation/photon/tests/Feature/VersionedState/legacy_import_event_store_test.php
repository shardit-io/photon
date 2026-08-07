<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Exceptions\MissingUpcasterException;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;

final class LegacyImportFixtureEvent extends LegacyDataImportedEvent
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $displayName,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 2;
    }
}

final class CurrentShapeRegularFixtureEvent extends Event
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $displayName,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 2;
    }
}

beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(LegacyImportFixtureEvent::class);
    $types->register(CurrentShapeRegularFixtureEvent::class);
});

function insertStoredFixtureRow(
    string $eventClass,
    string $aggregateId,
    array $payload,
    int $schemaVersion,
    array $metadata = [],
): string {
    $eventId = (string) Str::uuid7();

    DB::table(EventStore::TABLE)->insert([
        'event_id' => $eventId,
        'aggregate_type' => 'profile',
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => $eventClass,
        'schema_version' => $schemaVersion,
        'payload' => json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'metadata' => json_encode(array_merge([
            'parent_event_id' => null,
            'correlation_id' => null,
            'is_correction' => false,
            'is_internal' => false,
            'legacy_source' => 'legacy_profiles',
            'imported_at' => '2026-05-15T04:11:12.000000Z',
            'original_record_id' => '42',
            'is_legacy' => true,
            'corrects_event_id' => null,
            'restored_from' => null,
            'command_id' => null,
            'causation_id' => null,
            'actor' => null,
            'inverse_events' => [],
        ], $metadata), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'parent_event_id' => null,
        'release_id' => null,
        'operation_id' => null,
        'correlation_id' => null,
        'effective_at' => '2026-05-15 04:11:12.000000',
        'recorded_at' => '2026-05-15 04:11:12.000000',
        'bumps_aggregate_version' => false,
    ]);

    return $eventId;
}

it('serializes imported_at as UTC ISO-8601 in metadata arrays', function (): void {
    $metadata = new EventMetadata(
        legacySource: 'legacy_profiles',
        importedAt: new \DateTimeImmutable('2026-05-15T10:11:12+06:00'),
        originalRecordId: '42',
        isLegacy: true,
    );

    expect($metadata->toArray())->toMatchArray([
        'legacy_source' => 'legacy_profiles',
        'imported_at' => '2026-05-15T04:11:12.000000Z',
        'original_record_id' => '42',
        'is_legacy' => true,
    ]);

    $roundTrip = EventMetadata::fromArray($metadata->toArray());

    expect($roundTrip->importedAt?->format('Y-m-d\TH:i:s.u\Z'))->toBe('2026-05-15T04:11:12.000000Z')
        ->and($roundTrip->legacySource)->toBe('legacy_profiles')
        ->and($roundTrip->originalRecordId)->toBe('42')
        ->and($roundTrip->isLegacy)->toBeTrue();
});

it('preserves legacy metadata while causation enrichment fills command scope fields', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var CausationContext $causation */
    $causation = app(CausationContext::class);
    $aggregateId = (string) Str::uuid7();

    $causation->withCorrelation('corr-legacy-1', function () use ($causation, $store, $aggregateId): void {
        $causation->withCommand('cmd-legacy-1', function () use ($store, $aggregateId): void {
            $store->append(
                new LegacyImportFixtureEvent(
                    profileId: $aggregateId,
                    displayName: 'Ada',
                    metadata: new EventMetadata(
                        legacySource: 'legacy_profiles',
                        importedAt: new \DateTimeImmutable('2026-05-15T10:11:12+06:00'),
                        originalRecordId: '42',
                        isLegacy: true,
                    ),
                ),
                'profile',
                $aggregateId,
                0,
            );
        }, actor: 'migration:profiles');
    });

    $row = DB::table(EventStore::TABLE)
        ->where('aggregate_id', $aggregateId)
        ->first(['aggregate_version', 'metadata', 'bumps_aggregate_version']);

    expect((int) $row->aggregate_version)->toBe(0)
        ->and((bool) $row->bumps_aggregate_version)->toBeFalse();

    /** @var array<string, mixed> $storedMetadata */
    $storedMetadata = json_decode((string) $row->metadata, true, flags: JSON_THROW_ON_ERROR);

    expect($storedMetadata)->toMatchArray([
        'legacy_source' => 'legacy_profiles',
        'imported_at' => '2026-05-15T04:11:12.000000Z',
        'original_record_id' => '42',
        'is_legacy' => true,
        'correlation_id' => 'corr-legacy-1',
        'command_id' => 'cmd-legacy-1',
        'actor' => 'migration:profiles',
    ]);

    $events = iterator_to_array($store->loadStream('profile', $aggregateId), false);

    expect($events)->toHaveCount(1)
        ->and($events[0])->toBeInstanceOf(LegacyImportFixtureEvent::class)
        ->and($events[0]->metadata->legacySource)->toBe('legacy_profiles')
        ->and($events[0]->metadata->importedAt?->format('Y-m-d\TH:i:s.u\Z'))->toBe('2026-05-15T04:11:12.000000Z')
        ->and($events[0]->metadata->originalRecordId)->toBe('42')
        ->and($events[0]->metadata->isLegacy)->toBeTrue()
        ->and($events[0]->metadata->correlationId)->toBe('corr-legacy-1')
        ->and($events[0]->metadata->commandId)->toBe('cmd-legacy-1')
        ->and($events[0]->metadata->actor)->toBe('migration:profiles');
});

it('skips upcasters only for legacy-import markers', function (): void {
    $legacyAggregateId = (string) Str::uuid7();
    $regularAggregateId = (string) Str::uuid7();

    $legacyEventId = insertStoredFixtureRow(
        LegacyImportFixtureEvent::class,
        $legacyAggregateId,
        ['profileId' => $legacyAggregateId, 'displayName' => 'Ada'],
        schemaVersion: 1,
    );
    insertStoredFixtureRow(
        CurrentShapeRegularFixtureEvent::class,
        $regularAggregateId,
        ['profileId' => $regularAggregateId, 'displayName' => 'Ada'],
        schemaVersion: 1,
    );

    /** @var EventStore $store */
    $store = app(EventStore::class);

    $legacyEvents = iterator_to_array($store->loadStream('profile', $legacyAggregateId), false);

    expect($legacyEvents)->toHaveCount(1)
        ->and($legacyEvents[0])->toBeInstanceOf(LegacyImportFixtureEvent::class)
        ->and($legacyEvents[0]->eventId)->toBe($legacyEventId)
        ->and($legacyEvents[0]->displayName)->toBe('Ada');

    expect(fn () => iterator_to_array($store->loadStream('profile', $regularAggregateId), false))
        ->toThrow(MissingUpcasterException::class);
});
