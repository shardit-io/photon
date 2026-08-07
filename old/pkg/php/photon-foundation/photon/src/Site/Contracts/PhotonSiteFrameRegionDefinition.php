<?php

namespace Init\Photon\Site\Contracts;

use Init\Photon\Data\PhotonDocumentData;

interface PhotonSiteFrameRegionDefinition
{
    public function key(): string;

    public function label(): string;

    public function order(): int;

    public function documentKey(): string;

    public function lockedOnCanvas(): bool;

    public function fallbackDocument(): PhotonDocumentData;
}
