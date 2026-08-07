<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

use LogicException;

final class ReadBarrierRegistry
{
    /** @var array<string, ReadBarrier> */
    private array $barriers = [];

    public function register(ReadBarrier $barrier): void
    {
        $surface = $barrier->surface();

        if (isset($this->barriers[$surface])) {
            throw new LogicException(sprintf('Read barrier [%s] is already registered.', $surface));
        }

        $this->barriers[$surface] = $barrier;
    }

    public function for(string $surface): ReadBarrier
    {
        if (isset($this->barriers[$surface])) {
            return $this->barriers[$surface];
        }

        throw MissingReadBarrierException::forSurface($surface);
    }
}
