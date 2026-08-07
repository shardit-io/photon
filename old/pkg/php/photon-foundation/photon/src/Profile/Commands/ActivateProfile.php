<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Commands;

use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class ActivateProfile extends Command implements AggregateScopedCommand
{
    /**
     * @param  array<string, mixed>  $actor
     */
    public function __construct(
        public readonly string $profileId,
        public readonly string $activationKey,
        public readonly string $branchName,
        public readonly ?string $revisionId,
        public readonly array $actor,
    ) {
        parent::__construct(null);
    }

    public function aggregateType(): string
    {
        return Profile::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->profileId;
    }
}
