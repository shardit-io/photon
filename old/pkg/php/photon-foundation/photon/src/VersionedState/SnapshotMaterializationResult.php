<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

final readonly class SnapshotMaterializationResult
{
    private function __construct(
        public string $status,
        public ?string $reason = null,
        public ?int $aggregateVersion = null,
    ) {}

    public static function created(int $aggregateVersion): self
    {
        return new self('created', aggregateVersion: $aggregateVersion);
    }

    public static function skipped(string $reason): self
    {
        return new self('skipped', $reason);
    }

    public function wasCreated(): bool
    {
        return $this->status === 'created';
    }
}
