<?php

namespace Init\Photon\Pages\Contracts;

use Init\Photon\Pages\Support\PhotonPageRuntime;

interface PhotonPageRuntimeDataProvider
{
    /**
     * @return array<string, mixed>
     */
    public function resolve(PhotonPageRuntime $page): array;
}
