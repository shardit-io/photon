<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

final readonly class BatchTwoPhaseUploadRequest
{
    /**
     * @param list<TwoPhaseUploadRequest> $requests
     */
    public function __construct(
        public array $requests,
    ) {}
}
