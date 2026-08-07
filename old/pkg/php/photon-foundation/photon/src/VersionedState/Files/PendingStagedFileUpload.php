<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

final readonly class PendingStagedFileUpload
{
    public function __construct(
        public string $field,
        public StagedBlobReference $reference,
    ) {}
}
