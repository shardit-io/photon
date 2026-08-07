<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Crdt;

final class DocumentBodySnapshotRejected extends \RuntimeException
{
    public static function invalidContext(): self
    {
        return new self('Temporary upload context is invalid for document body snapshots.');
    }

    public static function ownerMismatch(): self
    {
        return new self('Temporary upload does not belong to the current actor.');
    }

    public static function wrongDocument(): self
    {
        return new self('Temporary upload was staged for a different Photon document.');
    }

    public static function missingPublishedBody(string $documentId): self
    {
        return new self(sprintf(
            'Cannot attach a draft body to page document [%s] without a published body to draft against.',
            $documentId,
        ));
    }
}
