<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Fixtures;

use Init\Photon\VersionedState\Command;

final class CreateProfile extends Command
{
    public function __construct(
        public readonly string $profileId,
        public readonly string $name,
        ?int $expectedAggregateVersion = null,
    ) {
        parent::__construct($expectedAggregateVersion);
    }
}
