<?php

namespace Init\Photon\Profiles\Exceptions;

use RuntimeException;

class ProfileBranchHeadMismatchException extends RuntimeException
{
    public function __construct(
        public readonly ?string $expectedHeadRevisionId,
        public readonly ?string $actualHeadRevisionId,
    ) {
        parent::__construct(sprintf(
            'Expected branch head [%s] does not match actual head [%s].',
            $expectedHeadRevisionId ?? 'null',
            $actualHeadRevisionId ?? 'null',
        ));
    }
}
