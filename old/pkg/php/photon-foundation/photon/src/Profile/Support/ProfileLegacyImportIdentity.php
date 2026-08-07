<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Support;

use Init\Photon\VersionedState\Migration\LegacyImportIdentity;
use Init\Photon\VersionedState\Migration\LegacyRecordIdentity;

final class ProfileLegacyImportIdentity
{
    public function __construct(
        private readonly LegacyImportIdentity $identity,
    ) {}

    public function eventId(string $legacySource, string $legacyRecordId): string
    {
        return $this->identity->eventIdFor(
            new LegacyRecordIdentity($legacySource, $legacyRecordId),
        );
    }

    public function alreadyImported(string $legacySource, string $legacyRecordId): bool
    {
        return $this->identity->alreadyImported(
            new LegacyRecordIdentity($legacySource, $legacyRecordId),
        );
    }
}
