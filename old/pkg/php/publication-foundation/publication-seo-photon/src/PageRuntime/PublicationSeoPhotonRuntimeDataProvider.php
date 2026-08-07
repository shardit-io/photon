<?php

namespace Init\PublicationSeoPhoton\PageRuntime;

use Init\PublicationSeoPhoton\PageSettings\PublicationSeoPhotonSynchronizer;
use Init\Photon\Pages\Contracts\PhotonPageRuntimeDataProvider;
use Init\Photon\Pages\Support\PhotonPageRuntime;

class PublicationSeoPhotonRuntimeDataProvider implements PhotonPageRuntimeDataProvider
{
    public function __construct(
        protected PublicationSeoPhotonSynchronizer $synchronizer,
    ) {
    }

    public function resolve(PhotonPageRuntime $page): array
    {
        return $this->synchronizer->resolveRuntimeData($page);
    }
}
