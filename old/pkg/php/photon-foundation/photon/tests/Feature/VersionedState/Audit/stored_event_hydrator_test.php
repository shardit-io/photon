<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Exceptions\MissingUpcasterException;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;
use Init\Photon\VersionedState\StoredEventEnvelope;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Upcaster;
use Init\Photon\VersionedState\UpcasterRegistry;

uses(RefreshDatabase::class);

final class StoredEventHydratorLegacyFixtureEvent extends LegacyDataImportedEvent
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

final class StoredEventHydratorRegularFixtureEvent extends Event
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

final class StoredEventHydratorV1ToV2Upcaster implements Upcaster
{
    public function upcast(array $payload, int $fromVersion): array
    {
        return [
            'profileId' => (string) ($payload['profileId'] ?? ''),
            'displayName' => (string) ($payload['name'] ?? ''),
        ];
    }
}

beforeEach(function (): void {
    app(EventTypeRegistry::class)->register(StoredEventHydratorLegacyFixtureEvent::class);
    app(EventTypeRegistry::class)->register(StoredEventHydratorRegularFixtureEvent::class);
});

function storedEventEnvelopeFor(string $eventType, int $schemaVersion, array $payload, array $metadataOverrides = []): StoredEventEnvelope
{
    return new StoredEventEnvelope(
        eventId: 'stored-event-1',
        appendOrder: 7,
        aggregateType: 'profile',
        aggregateId: 'profile-7',
        aggregateVersion: 1,
        eventType: $eventType,
        schemaVersion: $schemaVersion,
        payload: $payload,
        metadata: array_replace([
            'legacy_source' => 'legacy_profiles',
            'imported_at' => '2026-05-15T04:11:12.000000Z',
            'original_record_id' => '42',
            'is_legacy' => true,
        ], $metadataOverrides),
        parentEventId: null,
        releaseId: null,
        operationId: null,
        correlationId: null,
        effectiveAt: new DateTimeImmutable('2026-05-15 04:11:12 UTC'),
        recordedAt: new DateTimeImmutable('2026-05-15 04:11:12 UTC'),
        bumpsAggregateVersion: false,
    );
}

it('hydrates regular stored rows through the shared upcaster chain', function (): void {
    app(UpcasterRegistry::class)->register(
        StoredEventHydratorRegularFixtureEvent::class,
        1,
        new StoredEventHydratorV1ToV2Upcaster,
    );

    $event = app(StoredEventHydrator::class)->hydrate(
        storedEventEnvelopeFor(
            StoredEventHydratorRegularFixtureEvent::class,
            1,
            ['profileId' => 'profile-7', 'name' => 'Ada'],
            ['is_legacy' => false],
        ),
    );

    expect($event)->toBeInstanceOf(StoredEventHydratorRegularFixtureEvent::class)
        ->and($event->displayName)->toBe('Ada')
        ->and($event->metadata->legacySource)->toBe('legacy_profiles');
});

it('skips the upcaster registry when stored metadata marks the row as legacy', function (): void {
    $event = app(StoredEventHydrator::class)->hydrate(
        storedEventEnvelopeFor(
            StoredEventHydratorRegularFixtureEvent::class,
            1,
            ['profileId' => 'profile-7', 'displayName' => 'Ada'],
            ['is_legacy' => true],
        ),
    );

    expect($event)->toBeInstanceOf(StoredEventHydratorRegularFixtureEvent::class)
        ->and($event->displayName)->toBe('Ada')
        ->and($event->metadata->isLegacy)->toBeTrue();
});

it('still upcasts a legacy-import PHP class when stored metadata does not mark the row as legacy', function (): void {
    app(UpcasterRegistry::class)->register(
        StoredEventHydratorLegacyFixtureEvent::class,
        1,
        new StoredEventHydratorV1ToV2Upcaster,
    );

    $event = app(StoredEventHydrator::class)->hydrate(
        storedEventEnvelopeFor(
            StoredEventHydratorLegacyFixtureEvent::class,
            1,
            ['profileId' => 'profile-7', 'name' => 'Ada'],
            ['is_legacy' => false],
        ),
    );

    expect($event)->toBeInstanceOf(StoredEventHydratorLegacyFixtureEvent::class)
        ->and($event->displayName)->toBe('Ada')
        ->and($event->metadata->isLegacy)->toBeFalse();
});

it('fails closed when a non-legacy stored row has no required upcaster hop', function (): void {
    expect(fn () => app(StoredEventHydrator::class)->hydrate(
        storedEventEnvelopeFor(
            StoredEventHydratorRegularFixtureEvent::class,
            1,
            ['profileId' => 'profile-7', 'name' => 'Ada'],
            ['is_legacy' => false],
        ),
    ))->toThrow(MissingUpcasterException::class);
});
