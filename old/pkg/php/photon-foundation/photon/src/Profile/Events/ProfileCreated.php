<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Events;

use Init\Photon\VersionedState\Event;
use Init\Photon\VersionedState\EventMetadata;

final class ProfileCreated extends Event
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
        public readonly string $revisionId,
        public readonly array $tree,
        public readonly string $treeHash,
        public readonly bool $activate,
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
