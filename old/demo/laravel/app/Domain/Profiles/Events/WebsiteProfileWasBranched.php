<?php

declare(strict_types=1);

namespace App\Domain\Profiles\Events;

use Init\Photon\Profile\Contracts\ProfileBranchingEvent;
use Init\Photon\Profile\Events\ProfileWasBranched;
use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\PersistsAsEventType;

/**
 * Domain event representing that a Website Profile was branched.
 */
final class WebsiteProfileWasBranched extends Event implements PersistsAsEventType, ProfileBranchingEvent
{
    /**
     * @param  array<string, mixed>  $actor
     */
    public function __construct(
        public readonly string $branchName,
        public readonly string $sourceRevisionId,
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
        return $this->sourceRevisionId;
    }

    /**
     * @return array<string, mixed>
     */
    public function actor(): array
    {
        return $this->actor;
    }

    public function persistedEventType(): string
    {
        return ProfileWasBranched::class;
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
