<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Commands;

use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\Releases\Release;

final class CreateRelease extends Command implements AggregateScopedCommand
{
    /**
     * @param  list<string>  $dependsOnReleaseIds
     */
    public function __construct(
        public readonly string $aggregateId,
        public readonly string $name,
        public readonly array $dependsOnReleaseIds = [],
    ) {
        parent::__construct(0);
    }

    public function aggregateType(): string
    {
        return Release::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }
}
