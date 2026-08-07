<?php

namespace Init\PublicationSeoPhoton\PageSettings;

use Init\Photon\Pages\Contracts\PhotonPageSettingsExtension;
use Init\Photon\Pages\Support\PhotonPageRuntime;

class PublicationSeoPhotonPageSettingsExtension implements PhotonPageSettingsExtension
{
    public function __construct(
        protected PublicationSeoPhotonSynchronizer $synchronizer,
    ) {
    }

    public function key(): string
    {
        return 'seo';
    }

    public function supportsScope(PhotonPageRuntime $page, string $scope): bool
    {
        return $this->synchronizer->supportsScope($page, $scope);
    }

    public function resolve(PhotonPageRuntime $page, string $scope): mixed
    {
        return $this->synchronizer->resolve($page, $scope);
    }

    public function persist(PhotonPageRuntime $page, string $scope, mixed $value): void
    {
        $this->synchronizer->persist($page, $scope, $value);
    }
}
