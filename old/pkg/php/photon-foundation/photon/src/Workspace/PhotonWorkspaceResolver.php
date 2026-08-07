<?php

namespace Init\Photon\Workspace;

class PhotonWorkspaceResolver
{
    protected const PROFILE_MANAGER_CLASS = 'Init\\Photon\\Profiles\\Services\\WebsiteProfileManager';

    /**
     * @param array<string, mixed>|null $payload
     */
    public function fromPayload(?array $payload = null): PhotonWorkspace
    {
        return $this->resolve(PhotonWorkspace::fromPayload($payload));
    }

    public function resolve(?PhotonWorkspace $workspace = null): PhotonWorkspace
    {
        $workspace ??= new PhotonWorkspace();

        if (! $workspace->isDefault()) {
            return $workspace;
        }

        if (! class_exists(self::PROFILE_MANAGER_CLASS) || ! app()->bound(self::PROFILE_MANAGER_CLASS)) {
            return $workspace;
        }

        $manager = app(self::PROFILE_MANAGER_CLASS);

        if (! method_exists($manager, 'activeWorkspace')) {
            return $workspace;
        }

        $projected = $manager->activeWorkspace();

        if (! is_array($projected) || ! is_string($projected['profileId'] ?? null)) {
            return $workspace;
        }

        return PhotonWorkspace::fromPayload($projected);
    }
}
