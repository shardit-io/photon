<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final class ReleasePublishManifestEntry
{
    /**
     * @param  array<string, mixed>  $summary
     */
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly int $releaseVersion,
        public readonly int $liveVersionBefore,
        public readonly int $liveVersionAfter,
        public readonly array $summary = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'aggregate_type' => $this->aggregateType,
            'aggregate_id' => $this->aggregateId,
            'release_version' => $this->releaseVersion,
            'live_version_before' => $this->liveVersionBefore,
            'live_version_after' => $this->liveVersionAfter,
            'summary' => $this->summary,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            aggregateType: (string) ($payload['aggregate_type'] ?? ''),
            aggregateId: (string) ($payload['aggregate_id'] ?? ''),
            releaseVersion: max(0, (int) ($payload['release_version'] ?? 0)),
            liveVersionBefore: max(0, (int) ($payload['live_version_before'] ?? 0)),
            liveVersionAfter: max(0, (int) ($payload['live_version_after'] ?? 0)),
            summary: is_array($payload['summary'] ?? null) ? $payload['summary'] : [],
        );
    }
}
