<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class RenameProfile extends Command implements AggregateScopedCommand
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $name,
        ?int $expectedAggregateVersion = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }

    public function aggregateType(): string
    {
        return 'profile';
    }

    public function aggregateId(): string
    {
        return $this->profileId;
    }
}
