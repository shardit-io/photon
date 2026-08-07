<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class ProfileBranchesMerged extends Event
{
    /**
     * @param  list<string>  $parents
     * @param  array<string, mixed>  $changeSummary
     * @param  array<string, mixed>  $tree
     * @param  array<string, mixed>  $actor
     */
    public function __construct(
        public readonly string $profileId,
        public readonly string $revisionId,
        public readonly string $sourceBranch,
        public readonly string $targetBranch,
        public readonly array $parents,
        public readonly string $message,
        public readonly array $changeSummary,
        public readonly string $treeHash,
        public readonly array $tree,
        public readonly array $actor,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }
}
