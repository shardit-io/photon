<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final class DraftMergeSurface
{
    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $current
     * @param  array<string, mixed>  $draft
     * @param  list<string>  $draftChangedPaths
     * @param  list<string>  $releasedChangedPaths
     */
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly ?string $releaseId,
        public readonly string $draftBaseEventId,
        public readonly string $currentEventId,
        public readonly array $base,
        public readonly array $current,
        public readonly array $draft,
        public readonly array $draftChangedPaths,
        public readonly array $releasedChangedPaths,
    ) {}
}
