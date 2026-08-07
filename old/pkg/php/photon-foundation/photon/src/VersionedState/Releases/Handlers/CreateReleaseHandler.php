<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Handlers;

use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\Commands\CreateRelease;
use Init\Photon\VersionedState\Releases\DependencyGate;
use Init\Photon\VersionedState\Releases\Release;
use Init\Photon\VersionedState\Releases\ReleaseMutationGuard;

final class CreateReleaseHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly DependencyGate $dependencies,
        private readonly ReleaseMutationGuard $guard,
    ) {}

    public function handle(CreateRelease $command): void
    {
        $actor = $this->guard->authorize();
        $this->dependencies->assertNoSelfDependency($command->aggregateId, $command->dependsOnReleaseIds);
        $this->dependencies->assertReferencedReleasesExist($command->dependsOnReleaseIds);

        $this->events->append(
            $this->guard->stampActor(
                Release::create($command->name, $command->dependsOnReleaseIds),
                $actor,
            ),
            Release::TYPE,
            $command->aggregateId,
            0,
        );
    }
}
