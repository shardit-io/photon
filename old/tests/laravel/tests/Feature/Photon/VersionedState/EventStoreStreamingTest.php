<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Init\Photon\VersionedState\CausationContext;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Operations\OperationInverseRegistry;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ProjectorRegistry;
use Init\Photon\VersionedState\Releases\ReleaseAggregateVersionStore;
use Init\Photon\VersionedState\Serializer;
use Init\Photon\VersionedState\StoredEventHydrator;
use Init\Photon\VersionedState\Sagas\PersistedEventSagaStarter;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;

beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);

    app()->forgetInstance(EventStore::class);
    app()->bind(ProjectorRegistry::class, static fn (): ProjectorRegistry => new ProjectorRegistry);
});

function streamingEventStore(string $connection): EventStore
{
    return new EventStore(
        DB::connection($connection),
        app(Serializer::class),
        app(StoredEventHydrator::class),
        new ProjectorRegistry,
        app(ProjectorContext::class),
        new ReleaseAggregateVersionStore(DB::connection($connection)),
        new \Init\Photon\VersionedState\SnapshotStore(DB::connection($connection)),
        app(\Init\Photon\VersionedState\AggregateRegistry::class),
        app(CausationContext::class),
        new OperationInverseRegistry,
        app(PersistedEventSagaStarter::class),
    );
}

it('streams loadStream rows lazily via PDO cursor (Generator yields without buffering full set)', function (): void {
    $store = streamingEventStore('pgsql');
    $aggregateId = (string) Str::uuid7();

    $store->append(new ProfileCreated($aggregateId, 'Ada'), 'profile', $aggregateId, expectedAggregateVersion: 0);
    $rowCount = 200;
    for ($i = 0; $i < $rowCount; $i++) {
        $store->append(
            new ProfileRenamed($aggregateId, 'Name '.$i),
            'profile',
            $aggregateId,
            expectedAggregateVersion: 1 + $i,
        );
    }

    $iterator = $store->loadStream('profile', $aggregateId);
    expect($iterator)->toBeInstanceOf(Generator::class);

    $seen = 0;
    foreach ($iterator as $event) {
        $seen++;
        if ($seen >= 5) {
            break;
        }
    }
    expect($seen)->toBe(5);

    $all = iterator_to_array($store->loadStream('profile', $aggregateId), false);
    expect(count($all))->toBe($rowCount + 1);
});

it('rejects lockAndReadVersion when called outside a DB transaction', function (): void {
    // RefreshDatabase wraps the default 'pgsql' connection in an outer
    // transaction, which would defeat the transactionLevel guard. Use a
    // dedicated, non-wrapped connection so transactionLevel() is genuinely 0.
    $base = config('database.connections.pgsql');
    config(['database.connections.pgsql_guard' => $base]);
    DB::purge('pgsql_guard');

    try {
        $store = streamingEventStore('pgsql_guard');

        expect(DB::connection('pgsql_guard')->transactionLevel())->toBe(0);

        expect(fn () => $store->lockAndReadVersion('profile', (string) Str::uuid7()))
            ->toThrow(LogicException::class);

        $version = DB::connection('pgsql_guard')->transaction(
            fn () => $store->lockAndReadVersion('profile', (string) Str::uuid7()),
        );
        expect($version)->toBe(0);
    } finally {
        DB::disconnect('pgsql_guard');
    }
});
