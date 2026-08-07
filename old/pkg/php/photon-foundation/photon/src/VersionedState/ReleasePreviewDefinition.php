<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use Init\Photon\VersionedState\Releases\ReleasePreviewDriver;

final class ReleasePreviewDefinition
{
    /**
     * @param  class-string<ReleasePreviewDriver>  $driverClass
     */
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $payloadColumn,
        public readonly string $aggregateVersionColumn,
        public readonly string $driverClass,
    ) {}
}
