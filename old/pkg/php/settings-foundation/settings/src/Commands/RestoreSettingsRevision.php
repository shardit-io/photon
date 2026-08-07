<?php

declare(strict_types=1);

namespace Init\Settings\Commands;

use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\DefersExpectedVersionCheck;
use Init\Settings\Aggregates\Settings;

final class RestoreSettingsRevision extends Command implements AggregateScopedCommand, DefersExpectedVersionCheck
{
    public function __construct(
        public readonly string $aggregateId,
        public readonly string $revisionEventId,
        int $expectedAggregateVersion,
    ) {
        parent::__construct($expectedAggregateVersion);
    }

    public function aggregateType(): string
    {
        return Settings::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }
}
