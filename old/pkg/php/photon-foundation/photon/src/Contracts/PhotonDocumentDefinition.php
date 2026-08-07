<?php

namespace Init\Photon\Contracts;

use Init\Photon\Data\PhotonDocumentData;

interface PhotonDocumentDefinition
{
    public function resolve(): array|PhotonDocumentData;
}
