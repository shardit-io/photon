<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

use LogicException;

final class AsyncProjectorRegistry
{
    /** @var array<class-string<AsyncProjector>, AsyncProjector> */
    private array $projectors = [];

    public function register(AsyncProjector $projector): void
    {
        $class = $projector::class;

        if (isset($this->projectors[$class])) {
            throw new LogicException(sprintf('Async projector [%s] is already registered.', $class));
        }

        $this->projectors[$class] = $projector;
    }

    /**
     * @return iterable<AsyncProjector>
     */
    public function all(): iterable
    {
        return array_values($this->projectors);
    }

    /**
     * @param  class-string<AsyncProjector>  $projector
     */
    public function get(string $projector): ?AsyncProjector
    {
        return $this->projectors[$projector] ?? null;
    }
}
