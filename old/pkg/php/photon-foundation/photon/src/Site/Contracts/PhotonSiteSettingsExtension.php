<?php

namespace Init\Photon\Site\Contracts;

use Init\Photon\Workspace\PhotonWorkspace;

interface PhotonSiteSettingsExtension
{
    public function key(): string;

    public function resolve(PhotonWorkspace $workspace): mixed;

    public function persist(PhotonWorkspace $workspace, mixed $value): void;
}
