<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases\Commands;

use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\DefersExpectedVersionCheck;
use Init\Photon\VersionedState\Releases\Release;

final class CancelRelease extends Command implements AggregateScopedCommand, DefersExpectedVersionCheck
{
    public function __construct(
        public readonly string $aggregateId,
        int $expectedAggregateVersion,
        public readonly ?string $reason = null,
    ) {
        parent::__construct($expectedAggregateVersion);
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
