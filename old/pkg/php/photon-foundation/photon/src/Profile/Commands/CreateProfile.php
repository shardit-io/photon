<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Commands;

use Init\Photon\Profile\Aggregates\Profile;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class CreateProfile extends Command implements AggregateScopedCommand
{
    /**
     * @param  array<string, mixed>  $source
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $actor
     * @param  array<string, mixed>  $tree
     */
    public function __construct(
        public readonly string $profileId,
        public readonly string $key,
        public readonly string $name,
        public readonly array $source,
        public readonly array $meta,
        public readonly array $actor,
        public readonly array $tree,
        public readonly bool $activate,
    ) {
        parent::__construct(0);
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
