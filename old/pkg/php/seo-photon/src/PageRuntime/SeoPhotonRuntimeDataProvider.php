<?php

namespace Init\SeoPhoton\PageRuntime;

use Init\SeoPhoton\PageSettings\SeoPhotonPageSettingsSynchronizer;
use Init\Photon\Pages\Contracts\PhotonPageRuntimeDataProvider;
use Init\Photon\Pages\Support\PhotonPageRuntime;

class SeoPhotonRuntimeDataProvider implements PhotonPageRuntimeDataProvider
{
    public function __construct(
        protected SeoPhotonPageSettingsSynchronizer $synchronizer,
    ) {
    }

    public function resolve(PhotonPageRuntime $page): array
    {
        return $this->synchronizer->resolveRuntimeData($page);
    }
}
