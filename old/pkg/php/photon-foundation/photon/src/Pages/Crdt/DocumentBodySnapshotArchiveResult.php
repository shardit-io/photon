<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Crdt;

final readonly class DocumentBodySnapshotArchiveResult
{
    private function __construct(
        public string $status,
        public ?string $reason = null,
    ) {}

    public static function archived(): self
    {
        return new self('archived');
    }

    public static function retainedUnconfigured(): self
    {
        return new self('retained_unconfigured');
    }

    public static function retainedUnavailable(string $reason): self
    {
        return new self('retained_unavailable', $reason);
    }

    public static function retainedFailed(string $reason): self
    {
        return new self('retained_failed', $reason);
    }

    public function isArchived(): bool
    {
        return $this->status === 'archived';
    }
}
