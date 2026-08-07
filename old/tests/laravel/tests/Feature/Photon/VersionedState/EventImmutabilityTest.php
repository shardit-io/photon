<?php

declare(strict_types=1);

use Init\Photon\VersionedState\EventMetadata;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;

it('exposes readonly subclass payload and stamps schema version', function (): void {
    $event = new ProfileCreated(profileId: 'p-1', name: 'Acme');

    expect($event->profileId)->toBe('p-1')
        ->and($event->name)->toBe('Acme')
        ->and(ProfileCreated::schemaVersion())->toBe(1)
        ->and($event->eventId)->toBeString()->not->toBe('')
        ->and($event->metadata)->toBeInstanceOf(EventMetadata::class);
});

it('rejects writes to readonly payload props', function (): void {
    $event = new ProfileCreated('p-1', 'Acme');
    $event->name = 'mutated';
})->throws(Error::class);

it('returns a fresh instance from withMetadata without touching the original', function (): void {
    $event = new ProfileCreated('p-1', 'Acme');
    $copy = $event->withMetadata(new EventMetadata(correlationId: 'c-1'));

    expect($copy)->not->toBe($event)
        ->and($copy->metadata->correlationId)->toBe('c-1')
        ->and($event->metadata->correlationId)->toBeNull()
        ->and($copy->name)->toBe('Acme')
        ->and($copy->profileId)->toBe('p-1')
        ->and($copy->eventId)->toBe($event->eventId);
});

it('mints a UUIDv7 event id when none is provided', function (): void {
    $a = new ProfileCreated('p-1', 'Acme');
    $b = new ProfileCreated('p-1', 'Acme');

    expect($a->eventId)->not->toBe($b->eventId)
        ->and(strlen($a->eventId))->toBe(36);
});
