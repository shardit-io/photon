<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final class StaleDraftResolution
{
    public const MODE_IGNORED = 'ignored';

    public const MODE_AUTO_REBASE = 'auto_rebase';

    public const MODE_MERGE_REQUIRED = 'merge_required';

    public const MODE_MANUAL_REBASE_REQUIRED = 'manual_rebase_required';

    /**
     * @param  list<string>  $draftChangedPaths
     * @param  list<string>  $releasedChangedPaths
     */
    public function __construct(
        public readonly string $mode,
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly ?string $releaseId,
        public readonly ?DraftMergeSurface $surface = null,
        public readonly array $draftChangedPaths = [],
        public readonly array $releasedChangedPaths = [],
        public readonly bool $strictMode = false,
    ) {}

    public static function ignored(string $aggregateType, string $aggregateId, ?string $releaseId = null): self
    {
        return new self(
            mode: self::MODE_IGNORED,
            aggregateType: $aggregateType,
            aggregateId: $aggregateId,
            releaseId: $releaseId,
        );
    }

    public function allowsAutoRebase(): bool
    {
        return $this->mode === self::MODE_AUTO_REBASE;
    }

    public function requiresManualMerge(): bool
    {
        return $this->mode === self::MODE_MERGE_REQUIRED
            || $this->mode === self::MODE_MANUAL_REBASE_REQUIRED;
    }
}
