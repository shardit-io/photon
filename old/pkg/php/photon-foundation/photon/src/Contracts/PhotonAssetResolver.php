<?php

namespace Init\Photon\Contracts;

use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Models\PhotonDocument;

interface PhotonAssetResolver
{
    public function resolve(
        PhotonDocumentData $document,
        PhotonDocument $record,
    ): PhotonDocumentData;
}
