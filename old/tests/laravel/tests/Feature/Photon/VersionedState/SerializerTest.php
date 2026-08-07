<?php

declare(strict_types=1);

use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Exceptions\EventTypeMismatchException;
use Init\Photon\VersionedState\Exceptions\SchemaVersionMismatchException;
use Init\Photon\VersionedState\Serializer;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileHealthChecked;

it('serializes an event into the photon_events envelope shape', function (): void {
    $serializer = new Serializer;
    $event = new ProfileCreated(
        profileId: 'p-1',
        name: 'Acme',
        metadata: new EventMetadata(correlationId: 'c-1', isInternal: false),
    );

    $array = $serializer->toArray($event);

    expect($array['event_type'])->toBe(ProfileCreated::class)
        ->and($array['schema_version'])->toBe(1)
        ->and($array['event_id'])->toBe($event->eventId)
        ->and($array['payload'])->toBe(['profileId' => 'p-1', 'name' => 'Acme'])
        ->and($array['metadata']['correlation_id'])->toBe('c-1')
        ->and($array['metadata']['is_internal'])->toBeFalse();
});

it('round-trips an event through JSON preserving payload, eventId, and metadata', function (): void {
    $serializer = new Serializer;
    $event = new ProfileCreated(
        profileId: 'p-1',
        name: 'Acme',
        metadata: new EventMetadata(parentEventId: 'parent-7', correlationId: 'c-1'),
    );

    $json = $serializer->toJson($event);
    $hydrated = $serializer->fromJson($json, ProfileCreated::class);

    expect($hydrated)->toBeInstanceOf(ProfileCreated::class)
        ->and($hydrated->profileId)->toBe('p-1')
        ->and($hydrated->name)->toBe('Acme')
        ->and($hydrated->eventId)->toBe($event->eventId)
        ->and($hydrated->metadata->parentEventId)->toBe('parent-7')
        ->and($hydrated->metadata->correlationId)->toBe('c-1');
});

it('round-trips every EventMetadata field including correction/internal flags', function (): void {
    $serializer = new Serializer;
    $event = new ProfileCreated(
        profileId: 'p-1',
        name: 'Acme',
        metadata: new EventMetadata(
            parentEventId: 'p-event',
            correlationId: 'c-event',
            isCorrection: true,
            isInternal: true,
            correctsEventId: 'old-event',
            erased: true,
            erasedAt: new DateTimeImmutable('2026-05-20 09:15:00 UTC'),
            erasedSubject: 'subject-sender',
            erasedFields: ['senderBody', 'senderBody', 'recipientCopy'],
        ),
    );

    $hydrated = $serializer->fromJson($serializer->toJson($event), ProfileCreated::class);

    expect($hydrated->metadata->parentEventId)->toBe('p-event')
        ->and($hydrated->metadata->correlationId)->toBe('c-event')
        ->and($hydrated->metadata->isCorrection)->toBeTrue()
        ->and($hydrated->metadata->isInternal)->toBeTrue()
        ->and($hydrated->metadata->correctsEventId)->toBe('old-event')
        ->and($hydrated->metadata->erased)->toBeTrue()
        ->and($hydrated->metadata->erasedAt?->format('Y-m-d\\TH:i:s.u\\Z'))->toBe('2026-05-20T09:15:00.000000Z')
        ->and($hydrated->metadata->erasedSubject)->toBe('subject-sender')
        ->and($hydrated->metadata->erasedFields)->toBe(['recipientCopy', 'senderBody']);
});

it('rejects an envelope whose event_type does not match the requested class', function (): void {
    $serializer = new Serializer;
    $envelope = [
        'event_type' => ProfileHealthChecked::class,
        'event_id' => '00000000-0000-7000-8000-000000000000',
        'schema_version' => 1,
        'payload' => ['profileId' => 'p-1', 'name' => 'Acme'],
        'metadata' => [],
    ];

    $serializer->fromArray($envelope, ProfileCreated::class);
})->throws(EventTypeMismatchException::class);

it('throws SchemaVersionMismatchException on stale schema_version', function (): void {
    $serializer = new Serializer;
    $stale = json_encode([
        'event_type' => ProfileCreated::class,
        'event_id' => '00000000-0000-7000-8000-000000000000',
        'schema_version' => 0,
        'payload' => ['profileId' => 'p-1', 'name' => 'Acme'],
        'metadata' => [],
    ], JSON_THROW_ON_ERROR);

    $serializer->fromJson($stale, ProfileCreated::class);
})->throws(SchemaVersionMismatchException::class);
