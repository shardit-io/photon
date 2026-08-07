<?php

namespace Init\Photon\Workspace\Exceptions;

use RuntimeException;

class PhotonWorkspaceHeadMismatchException extends RuntimeException
{
    public function __construct(
        public readonly ?string $expectedRevisionId,
        public readonly ?string $currentRevisionId,
    ) {
        parent::__construct(sprintf(
            'Photon workspace head mismatch. Expected [%s], current [%s].',
            $expectedRevisionId ?? 'null',
            $currentRevisionId ?? 'null',
        ));
    }
}
