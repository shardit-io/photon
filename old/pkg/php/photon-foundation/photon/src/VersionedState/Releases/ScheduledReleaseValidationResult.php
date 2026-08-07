<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final readonly class ScheduledReleaseValidationResult
{
    private function __construct(
        public string $status,
        public ?string $message = null,
        public ?int $expectedAggregateVersion = null,
    ) {}

    public static function publishable(int $expectedAggregateVersion): self
    {
        return new self('publishable', expectedAggregateVersion: $expectedAggregateVersion);
    }

    public static function skip(): self
    {
        return new self('skip');
    }

    public static function blocked(string $message): self
    {
        return new self('blocked', $message);
    }

    public function shouldPublish(): bool
    {
        return $this->status === 'publishable' && $this->expectedAggregateVersion !== null;
    }

    public function shouldRecordFailure(): bool
    {
        return $this->status === 'blocked' && $this->message !== null;
    }
}
