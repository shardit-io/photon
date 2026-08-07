<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final class ReleaseDependencyValidator
{
    public function __construct(
        private readonly DependencyGate $gate,
    ) {}

    /**
     * @param  list<string>  $dependsOnReleaseIds
     */
    public function assertNoSelfDependency(string $releaseId, array $dependsOnReleaseIds): void
    {
        $this->gate->assertNoSelfDependency($releaseId, $dependsOnReleaseIds);
    }

    /**
     * @param  list<string>  $dependsOnReleaseIds
     */
    public function assertReferencedReleasesExist(array $dependsOnReleaseIds): void
    {
        $this->gate->assertReferencedReleasesExist($dependsOnReleaseIds);
    }

    public function assertPublishableDependencies(Release $release): void
    {
        $this->gate->assertPublishable($release);
    }
}
