<?php

namespace Init\Photon\Assets;

use Init\Photon\Contracts\PhotonAssetResolver;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Models\PhotonDocument;

class PassthroughPhotonAssetResolver implements PhotonAssetResolver
{
    public function resolve(
        PhotonDocumentData $document,
        PhotonDocument $record,
    ): PhotonDocumentData {
        return $document;
    }
}
