<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Events;

use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;

final class ProfileSnapshotImported extends LegacyDataImportedEvent
{
    /**
     * @param  array<string, mixed>  $profile
     * @param  list<string>  $parents
     * @param  array<string, mixed>  $actor
     * @param  array<string, mixed>  $changeSummary
     * @param  array<string, mixed>  $tree
     */
    public function __construct(
        public readonly string $profileId,
        public readonly string $legacyRevisionId,
        public readonly array $profile,
        public readonly string $branchName,
        public readonly array $parents,
        public readonly string $message,
        public readonly array $actor,
        public readonly array $changeSummary,
        public readonly string $treeHash,
        public readonly array $tree,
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
