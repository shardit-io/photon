<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;

/**
 * Foundation regression coverage for the EventStore append → loadStream
 * round-trip plus optimistic-concurrency invariant.
 *
 * Cross-connection race ownership stays in
 * tests/laravel/tests/Feature/Photon/VersionedState/ConcurrencyTest.php so
 * the same assertion does not drift between two locations.
 */
beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);
});

it('round-trips payload, aggregate_version, and metadata triad through append → loadStream', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = (string) Str::uuid7();
    $correlationId = (string) Str::uuid7();
    $commandId = (string) Str::uuid7();
    $meta = new EventMetadata(correlationId: $correlationId, commandId: $commandId, causationId: $commandId);

    $store->append(
        (new ProfileCreated($id, 'Ada'))->withMetadata($meta),
        'profile',
        $id,
        expectedAggregateVersion: 0,
    );
    $store->append(
        (new ProfileRenamed($id, 'Ada Lovelace'))->withMetadata($meta),
        'profile',
        $id,
        expectedAggregateVersion: 1,
    );

    /** @var list<\Init\Photon\VersionedState\Event> $loaded */
    $loaded = iterator_to_array($store->loadStream('profile', $id), false);

    expect($loaded)->toHaveCount(2);
    expect($loaded[0])->toBeInstanceOf(ProfileCreated::class);
    expect($loaded[1])->toBeInstanceOf(ProfileRenamed::class);

    /** @var ProfileCreated $first */
    $first = $loaded[0];
    /** @var ProfileRenamed $second */
    $second = $loaded[1];

    expect($first->name)->toBe('Ada')
        ->and($second->name)->toBe('Ada Lovelace');

    expect($first->metadata->correlationId)->toBe($correlationId)
        ->and($first->metadata->commandId)->toBe($commandId)
        ->and($first->metadata->causationId)->toBe($commandId);

    $rows = DB::table('photon_events')
        ->where('aggregate_id', $id)
        ->orderBy('aggregate_version')
        ->get(['aggregate_version']);

    expect((int) $rows[0]->aggregate_version)->toBe(1)
        ->and((int) $rows[1]->aggregate_version)->toBe(2);
});

it('raises ConcurrencyException with expected/actual versions populated on stale append', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    $id = (string) Str::uuid7();

    $store->append(new ProfileCreated($id, 'Ada'), 'profile', $id, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($id, 'Ada L.'), 'profile', $id, expectedAggregateVersion: 1);

    try {
        $store->append(new ProfileRenamed($id, 'stale'), 'profile', $id, expectedAggregateVersion: 0);
        expect(false)->toBeTrue('expected ConcurrencyException');
    } catch (ConcurrencyException $e) {
        expect($e->aggregateType)->toBe('profile')
            ->and($e->aggregateId)->toBe($id)
            ->and($e->expectedVersion)->toBe(0)
            ->and($e->actualVersion)->toBe(2);
    }
});
