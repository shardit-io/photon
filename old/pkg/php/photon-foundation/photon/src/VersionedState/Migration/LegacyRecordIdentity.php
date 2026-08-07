<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Migration;

use LogicException;

final class LegacyRecordIdentity
{
    public function __construct(
        public readonly string $legacySource,
        public readonly string $legacyRecordId,
    ) {
        if (trim($this->legacySource) === '') {
            throw new LogicException('Legacy source must be a non-empty string.');
        }

        if (trim($this->legacyRecordId) === '') {
            throw new LogicException('Legacy record id must be a non-empty string.');
        }
    }

    /**
     * @return array{legacySource:string,legacyRecordId:string}
     */
    public function toArray(): array
    {
        return [
            'legacySource' => $this->legacySource,
            'legacyRecordId' => $this->legacyRecordId,
        ];
    }
}
