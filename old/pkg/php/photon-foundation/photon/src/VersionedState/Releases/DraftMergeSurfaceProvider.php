<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

interface DraftMergeSurfaceProvider
{
    public function surface(string $aggregateId, ?string $releaseId = null): ?DraftMergeSurface;

    public function autoRebase(DraftMergeSurface $surface): DraftMergeResult;

    /**
     * @param  array<string, string>  $fieldSelections
     */
    public function resolveManual(DraftMergeSurface $surface, array $fieldSelections): DraftMergeResult;
}
