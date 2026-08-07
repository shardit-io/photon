<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class CleanupStagedBlobActivity extends PhotonActivity
{
    public function __construct(
        private readonly BlobStorage $blobStorage,
    ) {}

    public function cleanup(TwoPhaseUploadRequest $request): void
    {
        AssertNoSideEffectsDuringReplay::assert('Blob staging cleanup must not run during replay.');

        $this->blobStorage->deleteStagedBlob($request->stagedBlob);
    }
}
