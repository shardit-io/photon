<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\EventTypeRegistry;
use Init\Photon\VersionedState\Projector;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Photon\VersionedState\ReplayContext;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileCreated;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileRenamed;

/**
 * Foundation regression coverage for ReplayContext as observed by Projector
 * subclasses: the flag must be visible to projectors during a replay scope,
 * and must be restored after a projector throws (Phase 2.10 ADR — try/finally
 * guarantee).
 */
beforeEach(function (): void {
    /** @var EventTypeRegistry $types */
    $types = app(EventTypeRegistry::class);
    $types->register(ProfileCreated::class);
    $types->register(ProfileRenamed::class);
});

it('exposes isReplaying() to projectors during replay and reverts during forward dispatch', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var ReplayContext $replay */
    $replay = app(ReplayContext::class);

    $observed = [];
    $projector = new class($observed) extends Projector
    {
        /** @param array<int, bool> $observed */
        public function __construct(private array &$observed) {}

        protected function applyProfileCreated(ProfileCreated $event): void
        {
            $this->observed[] = $this->isReplayingProbe();
        }

        protected function applyProfileRenamed(ProfileRenamed $event): void
        {
            $this->observed[] = $this->isReplayingProbe();
        }

        public function isReplayingProbe(): bool
        {
            return app(ProjectorContext::class)->isReplaying();
        }
    };

    $aggregateId = (string) Str::uuid7();
    $store->append(new ProfileCreated($aggregateId, 'A'), 'profile', $aggregateId, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($aggregateId, 'B'), 'profile', $aggregateId, expectedAggregateVersion: 1);

    // Replay the persisted stream — projector dispatch must observe isReplaying() === true.
    $replay->replaying(function () use ($store, $aggregateId, $projector): void {
        $projector->project($store->loadStream('profile', $aggregateId));
    });

    // Forward dispatch outside any replay scope — same projector, isReplaying() === false.
    $projector->project([new ProfileCreated($aggregateId, 'C')]);

    expect($observed)->toBe([true, true, false]);
});

it('restores the replay flag after a projector throws inside the scope', function (): void {
    /** @var EventStore $store */
    $store = app(EventStore::class);
    /** @var ReplayContext $replay */
    $replay = app(ReplayContext::class);

    $aggregateId = (string) Str::uuid7();
    $store->append(new ProfileCreated($aggregateId, 'A'), 'profile', $aggregateId, expectedAggregateVersion: 0);
    $store->append(new ProfileRenamed($aggregateId, 'B'), 'profile', $aggregateId, expectedAggregateVersion: 1);

    $boom = new RuntimeException('projector blew up mid-replay');
    $hits = 0;
    $projector = new class($hits, $boom) extends Projector
    {
        public function __construct(private int &$hits, private RuntimeException $boom) {}

        protected function applyProfileCreated(ProfileCreated $event): void
        {
            $this->hits++;
        }

        protected function applyProfileRenamed(ProfileRenamed $event): void
        {
            throw $this->boom;
        }
    };

    expect(static fn () => $replay->replaying(function () use ($store, $aggregateId, $projector): void {
        $projector->project($store->loadStream('profile', $aggregateId));
    }))->toThrow(RuntimeException::class, 'projector blew up mid-replay');

    expect($hits)->toBe(1);

    // Phase 2.10 ADR — replay flag MUST be cleared after the throw.
    expect($replay->isReplaying())->toBeFalse();
    expect(app(ProjectorContext::class)->isReplaying())->toBeFalse();
    expect(app(ProjectorContext::class)->isApplying())->toBeFalse();
});
