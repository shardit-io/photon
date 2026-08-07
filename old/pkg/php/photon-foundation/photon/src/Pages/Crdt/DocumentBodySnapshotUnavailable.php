<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Crdt;

final class DocumentBodySnapshotUnavailable extends \RuntimeException
{
    public static function remediationRequired(string $snapshotUrl): self
    {
        return new self(sprintf(
            'Document body snapshot [%s] requires photon:document-body:backfill-blob-references before it can be read.',
            $snapshotUrl,
        ));
    }

    public static function missing(string $snapshotUrl): self
    {
        return new self(sprintf('Document body snapshot [%s] is unavailable.', $snapshotUrl));
    }

    public static function corrupt(string $snapshotUrl): self
    {
        return new self(sprintf('Document body snapshot [%s] failed integrity validation.', $snapshotUrl));
    }
}
