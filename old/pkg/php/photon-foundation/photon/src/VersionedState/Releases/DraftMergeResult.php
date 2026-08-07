<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final class DraftMergeResult
{
    /**
     * @param  array<string, mixed>  $draftPayload
     * @param  list<string>  $draftChangedPaths
     * @param  list<string>  $releasedChangedPaths
     * @param  array<string, string>  $fieldSelections
     */
    public function __construct(
        public readonly string $aggregateId,
        public readonly string $slug,
        public readonly array $draftPayload,
        public readonly string $rebasedToEventId,
        public readonly array $draftChangedPaths,
        public readonly array $releasedChangedPaths,
        public readonly array $fieldSelections = [],
    ) {}
}
