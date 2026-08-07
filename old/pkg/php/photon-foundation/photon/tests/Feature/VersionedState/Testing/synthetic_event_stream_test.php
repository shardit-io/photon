<?php

declare(strict_types=1);

use Init\Photon\VersionedState\DoesNotIncrementAggregateVersion;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\HydratedStream;
use Init\Photon\VersionedState\Snapshot;
use Init\Photon\VersionedState\Testing\SyntheticEventEnvelope;
use Init\Photon\VersionedState\Testing\SyntheticEventStream;
use Init\Photon\VersionedState\Testing\TestClock;

/**
 * Inline fixture events kept local to this self-test so the pkg need not
 * depend on app-side fixtures.
 */
final class SyntheticStreamFixtureCreated extends Event
{
    public function __construct(
        public readonly string $name,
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

final class SyntheticStreamFixtureRenamed extends Event
{
    public function __construct(
        public readonly string $name,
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

final class SyntheticStreamFixtureCorrected extends Event implements DoesNotIncrementAggregateVersion
{
    public function __construct(
        public readonly string $name,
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

it('exposes parallel stream() and envelopes() channels with bumped versions', function (): void {
    $stream = SyntheticEventStream::for('profile', 'p1')
        ->append(new SyntheticStreamFixtureCreated('Ada'))
        ->append(new SyntheticStreamFixtureRenamed('Bob'))
        ->build();

    $hydrated = $stream->stream();
    expect($hydrated)->toBeInstanceOf(HydratedStream::class);
    expect($hydrated->snapshot)->toBeNull();

    $events = iterator_to_array($hydrated->events, false);
    expect($events)->toHaveCount(2);
    expect($events[0])->toBeInstanceOf(SyntheticStreamFixtureCreated::class);
    expect($events[1])->toBeInstanceOf(SyntheticStreamFixtureRenamed::class);

    $envelopes = $stream->envelopes();
    expect($envelopes)->toHaveCount(2);
    expect($envelopes[0])->toBeInstanceOf(SyntheticEventEnvelope::class);
    expect($envelopes[0]->version)->toBe(1);
    expect($envelopes[1]->version)->toBe(2);
});

it('does not bump version for DoesNotIncrementAggregateVersion events', function (): void {
    $stream = SyntheticEventStream::for('profile', 'p1')
        ->append(new SyntheticStreamFixtureCreated('Ada'))
        ->append(new SyntheticStreamFixtureCorrected('Ada Lovelace'))
        ->append(new SyntheticStreamFixtureRenamed('Bob'))
        ->build();

    $versions = array_map(
        static fn (SyntheticEventEnvelope $e): int => $e->version,
        $stream->envelopes(),
    );

    expect($versions)->toBe([1, 1, 2]);
});

it('respects an explicit clock for default timestamps', function (): void {
    $clock = TestClock::freeze('2026-05-04T12:00:00Z');

    try {
        $stream = SyntheticEventStream::for('profile', 'p1')
            ->append(new SyntheticStreamFixtureCreated('Ada'))
            ->append(
                new SyntheticStreamFixtureRenamed('Bob'),
                effectiveAt: new DateTimeImmutable('2026-05-01T00:00:00Z'),
                recordedAt: new DateTimeImmutable('2026-05-04T12:00:00Z'),
            )
            ->build();

        $envelopes = $stream->envelopes();
        expect($envelopes[0]->effectiveAt->format(DATE_ATOM))->toBe('2026-05-04T12:00:00+00:00');
        expect($envelopes[0]->recordedAt->format(DATE_ATOM))->toBe('2026-05-04T12:00:00+00:00');
        expect($envelopes[1]->effectiveAt->format(DATE_ATOM))->toBe('2026-05-01T00:00:00+00:00');
        expect($envelopes[1]->recordedAt->format(DATE_ATOM))->toBe('2026-05-04T12:00:00+00:00');
    } finally {
        $clock->release();
    }
});

it('seeds the version counter from the snapshot when one is provided', function (): void {
    $snapshot = new Snapshot(
        aggregateType: 'profile',
        aggregateId: 'p1',
        atAggregateVersion: 5,
        payload: ['name' => 'Ada'],
        schemaVersion: 1,
        createdAt: new DateTimeImmutable('2026-05-04T12:00:00Z'),
    );

    $stream = SyntheticEventStream::for('profile', 'p1')
        ->withSnapshot($snapshot)
        ->append(new SyntheticStreamFixtureRenamed('Bob'))
        ->build();

    expect($stream->envelopes()[0]->version)->toBe(6);
    expect($stream->stream()->snapshot)->toBe($snapshot);
});

it('rejects mutations after build()', function (): void {
    $stream = SyntheticEventStream::for('profile', 'p1')
        ->append(new SyntheticStreamFixtureCreated('Ada'))
        ->build();

    expect(fn () => $stream->append(new SyntheticStreamFixtureRenamed('Bob')))
        ->toThrow(LogicException::class);
});

it('build() is idempotent', function (): void {
    $stream = SyntheticEventStream::for('profile', 'p1')
        ->append(new SyntheticStreamFixtureCreated('Ada'));

    $stream->build();
    $stream->build();

    expect($stream->envelopes())->toHaveCount(1);
});
