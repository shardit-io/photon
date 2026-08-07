<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Events;

use Init\Photon\Profile\Contracts\ProfileBranchingEvent;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class ProfileBranchCreated extends Event implements ProfileBranchingEvent
{
    /**
     * @param  array<string, mixed>  $actor
     */
    public function __construct(
        public readonly string $profileId,
        public readonly string $branchName,
        public readonly string $fromRevisionId,
        public readonly array $actor,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public function branchName(): string
    {
        return $this->branchName;
    }

    public function sourceRevisionId(): string
    {
        return $this->fromRevisionId;
    }

    /**
     * @return array<string, mixed>
     */
    public function actor(): array
    {
        return $this->actor;
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
