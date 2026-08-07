<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Handlers;

use Init\Photon\VersionedState\ConcurrencyException;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Commands\UpdateReleaseDetails;
use Init\Photon\VersionedState\Releases\DependencyGate;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;

final class UpdateReleaseDetailsHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly DependencyGate $dependencies,
        private readonly ReleaseMutationGuard $guard,
    ) {}

    public function handle(UpdateReleaseDetails $command): void
    {
        $actor = $this->guard->authorize();
        $this->dependencies->assertNoSelfDependency($command->aggregateId, $command->dependsOnReleaseIds);

        $aggregate = Release::reconstitute($this->events->loadStream(Release::TYPE, $command->aggregateId));

        if (! $aggregate->exists()) {
            throw new \LogicException(sprintf('Cannot update missing release [%s].', $command->aggregateId));
        }

        if ($aggregate->version() !== $command->expectedAggregateVersion) {
            throw ConcurrencyException::between(
                Release::TYPE,
                $command->aggregateId,
                $command->expectedAggregateVersion,
                $aggregate->version(),
            );
        }

        $this->dependencies->assertReferencedReleasesExist($command->dependsOnReleaseIds);

        $this->events->append(
            $this->guard->stampActor(
                $aggregate->updateDetails($command->name, $command->dependsOnReleaseIds),
                $actor,
            ),
            Release::TYPE,
            $command->aggregateId,
            $command->expectedAggregateVersion,
        );
    }
}
