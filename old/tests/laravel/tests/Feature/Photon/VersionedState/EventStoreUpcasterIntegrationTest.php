<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Exceptions\MissingUpcasterException;
use Init\Photon\VersionedState\History\OrderedEventRowSource;
use Init\Photon\VersionedState\UpcasterRegistry;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileV1ToV2Upcaster;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileV2Event;

function insertLegacyV1Row(string $aggregateId, string $eventId, string $name, int $schemaVersion = 1, array $metadataExtras = []): array
{
    $metadata = array_merge([
        'parent_event_id' => null,
        'correlation_id' => null,
        'is_correction' => false,
        'is_internal' => false,
        'corrects_event_id' => null,
    ], $metadataExtras);

    $row = [
        'event_id' => $eventId,
        'aggregate_type' => 'profile',
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => ProfileV2Event::class,
        'schema_version' => $schemaVersion,
        'payload' => json_encode(['profileId' => $aggregateId, 'name' => $name], JSON_THROW_ON_ERROR),
        'metadata' => json_encode($metadata, JSON_THROW_ON_ERROR),
        'parent_event_id' => $metadata['parent_event_id'],
        'release_id' => null,
        'operation_id' => null,
        'correlation_id' => $metadata['correlation_id'],
        'effective_at' => '2026-05-03 12:00:00.000000',
        'recorded_at' => '2026-05-03 12:00:00.000000',
        'bumps_aggregate_version' => true,
    ];

    DB::table(EventStore::TABLE)->insert($row);

    return $row;
}

beforeEach(function (): void {
    app()->forgetInstance(EventStore::class);
    app()->forgetInstance(OrderedEventRowSource::class);

    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileV2Event::class);
});

it('upcasts a v1 stored row to the current v2 shape on loadStream', function (): void {
    /** @var UpcasterRegistry $registry */
    $registry = app(UpcasterRegistry::class);
    $registry->register(ProfileV2Event::class, 1, new ProfileV1ToV2Upcaster);

    $aggregateId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();
    insertLegacyV1Row($aggregateId, $eventId, 'Ada');

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $events = iterator_to_array($store->loadStream('profile', $aggregateId), false);

    expect($events)->toHaveCount(1);
    $event = $events[0];

    expect($event)->toBeInstanceOf(ProfileV2Event::class)
        ->and($event->profileId)->toBe($aggregateId)
        ->and($event->displayName)->toBe('Ada')
        ->and($event->eventId)->toBe($eventId);
});

it('preserves envelope identity (event_id, metadata) through upcasting', function (): void {
    /** @var UpcasterRegistry $registry */
    $registry = app(UpcasterRegistry::class);
    $registry->register(ProfileV2Event::class, 1, new ProfileV1ToV2Upcaster);

    $aggregateId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();
    $correlationId = (string) Str::uuid7();
    $parentEventId = (string) Str::uuid7();
    insertLegacyV1Row($aggregateId, $eventId, 'Grace', metadataExtras: [
        'parent_event_id' => $parentEventId,
        'correlation_id' => $correlationId,
        'is_correction' => false,
    ]);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $events = iterator_to_array($store->loadStream('profile', $aggregateId), false);

    expect($events[0]->eventId)->toBe($eventId)
        ->and($events[0]->metadata->correlationId)->toBe($correlationId)
        ->and($events[0]->metadata->parentEventId)->toBe($parentEventId)
        ->and($events[0]->metadata->isCorrection)->toBeFalse();
});

it('does NOT consult the upcaster when stored equals current schema_version', function (): void {
    /** @var UpcasterRegistry $registry */
    $registry = app(UpcasterRegistry::class);
    // No upcaster registered — must not be called for stored=current=2.

    $aggregateId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();
    DB::table(EventStore::TABLE)->insert([
        'event_id' => $eventId,
        'aggregate_type' => 'profile',
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => ProfileV2Event::class,
        'schema_version' => 2,
        'payload' => json_encode(['profileId' => $aggregateId, 'displayName' => 'Linus'], JSON_THROW_ON_ERROR),
        'metadata' => json_encode([
            'parent_event_id' => null,
            'correlation_id' => null,
            'is_correction' => false,
            'is_internal' => false,
            'corrects_event_id' => null,
        ], JSON_THROW_ON_ERROR),
        'parent_event_id' => null,
        'release_id' => null,
        'operation_id' => null,
        'correlation_id' => null,
        'effective_at' => '2026-05-03 12:00:00.000000',
        'recorded_at' => '2026-05-03 12:00:00.000000',
        'bumps_aggregate_version' => true,
    ]);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $events = iterator_to_array($store->loadStream('profile', $aggregateId), false);

    expect($events[0])->toBeInstanceOf(ProfileV2Event::class)
        ->and($events[0]->displayName)->toBe('Linus');
});

it('raises MissingUpcasterException when a hop is unregistered', function (): void {
    // No registration — registry has no v1→v2 hop for this type.

    $aggregateId = (string) Str::uuid7();
    insertLegacyV1Row($aggregateId, (string) Str::uuid7(), 'Ada');

    /** @var EventStore $store */
    $store = app(EventStore::class);

    expect(fn () => iterator_to_array($store->loadStream('profile', $aggregateId), false))
        ->toThrow(MissingUpcasterException::class);
});

it('refuses to read newer-than-code rows (stored > current)', function (): void {
    $aggregateId = (string) Str::uuid7();
    insertLegacyV1Row($aggregateId, (string) Str::uuid7(), 'Ada', schemaVersion: 99);

    /** @var EventStore $store */
    $store = app(EventStore::class);

    expect(fn () => iterator_to_array($store->loadStream('profile', $aggregateId), false))
        ->toThrow(MissingUpcasterException::class, 'Downcasting is not supported');
});

it('upcasts via loadByCorrelation as well (single hydration path covers all load* methods)', function (): void {
    /** @var UpcasterRegistry $registry */
    $registry = app(UpcasterRegistry::class);
    $registry->register(ProfileV2Event::class, 1, new ProfileV1ToV2Upcaster);

    $aggregateId = (string) Str::uuid7();
    $eventId = (string) Str::uuid7();
    $correlationId = (string) Str::uuid7();
    DB::table(EventStore::TABLE)->insert([
        'event_id' => $eventId,
        'aggregate_type' => 'profile',
        'aggregate_id' => $aggregateId,
        'aggregate_version' => 1,
        'event_type' => ProfileV2Event::class,
        'schema_version' => 1,
        'payload' => json_encode(['profileId' => $aggregateId, 'name' => 'Ada'], JSON_THROW_ON_ERROR),
        'metadata' => json_encode([
            'parent_event_id' => null,
            'correlation_id' => $correlationId,
            'is_correction' => false,
            'is_internal' => false,
            'corrects_event_id' => null,
        ], JSON_THROW_ON_ERROR),
        'parent_event_id' => null,
        'release_id' => null,
        'operation_id' => null,
        'correlation_id' => $correlationId,
        'effective_at' => '2026-05-03 12:00:00.000000',
        'recorded_at' => '2026-05-03 12:00:00.000000',
        'bumps_aggregate_version' => true,
    ]);

    /** @var EventStore $store */
    $store = app(EventStore::class);
    $events = iterator_to_array($store->loadByCorrelation($correlationId), false);

    expect($events[0]->displayName)->toBe('Ada');
});
