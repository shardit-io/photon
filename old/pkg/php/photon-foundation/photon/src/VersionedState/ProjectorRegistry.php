<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

/**
 * Tiny explicit collection of projectors that EventStore::append dispatches
 * each just-persisted event into, synchronously, inside the same
 * DB::transaction as the INSERT.
 *
 * Async dispatch / queue routing is deliberately out of scope for v1 and
 * would replace this surface in a later slice.
 */
final class ProjectorRegistry
{
    /** @var array<int, Projector> */
    private array $projectors = [];

    public function register(Projector $projector): void
    {
        $this->projectors[] = $projector;
    }

    /**
     * @return iterable<Projector>
     */
    public function all(): iterable
    {
        return $this->projectors;
    }
}
