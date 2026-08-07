<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Handlers;

use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Commands\CancelRelease;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;

final class CancelReleaseHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly ReleaseMutationGuard $guard,
    ) {}

    public function handle(CancelRelease $command): void
    {
        $actor = $this->guard->authorize();
        $aggregate = Release::reconstitute($this->events->loadStream(Release::TYPE, $command->aggregateId));

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf('Cannot cancel missing release [%s].', $command->aggregateId));
        }

        if ($aggregate->version() !== $command->expectedAggregateVersion) {
            throw ConcurrencyException::between(
                Release::TYPE,
                $command->aggregateId,
                $command->expectedAggregateVersion,
                $aggregate->version(),
            );
        }

        $this->events->append(
            $this->guard->stampActor($aggregate->cancel($command->reason), $actor),
            Release::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
