<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * Resolution-strategy payload for a Reference. Immutable.
 *
 * Each binding kind carries only the fields it needs:
 *  - PinnedRevision: pinnedAggregateVersion required
 *  - PinnedTime:     pinnedTime required
 *  - Sample:         metadata['sample_id'] required
 *  - Live:           no extra fields
 *
 * Constructor enforces these so callers cannot construct an internally
 * inconsistent Binding (e.g. PinnedRevision without a version).
 */
final class Binding
{
    public static function live(): self
    {
        return new self(kind: BindingKind::Live);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function pinnedRevision(int $aggregateVersion, array $metadata = []): self
    {
        return new self(
            kind: BindingKind::PinnedRevision,
            pinnedAggregateVersion: $aggregateVersion,
            metadata: $metadata,
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function pinnedTime(DateTimeImmutable $pinnedTime, array $metadata = []): self
    {
        return new self(
            kind: BindingKind::PinnedTime,
            pinnedTime: $pinnedTime,
            metadata: $metadata,
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function sample(string $sampleId, array $metadata = []): self
    {
        return new self(
            kind: BindingKind::Sample,
            metadata: ['sample_id' => $sampleId] + $metadata,
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function __construct(
        public readonly BindingKind $kind,
        public readonly ?int $pinnedAggregateVersion = null,
        public readonly ?DateTimeImmutable $pinnedTime = null,
        public readonly array $metadata = [],
    ) {
        match ($kind) {
            BindingKind::Live => $this->assertLive(),
            BindingKind::PinnedRevision => $this->assertPinnedRevision(),
            BindingKind::PinnedTime => $this->assertPinnedTime(),
            BindingKind::Sample => $this->assertSample(),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'kind' => $this->kind->value,
            'pinned_aggregate_version' => $this->pinnedAggregateVersion,
            'pinned_time' => $this->pinnedTime?->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'),
            'metadata' => $this->metadata,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $rawTime = $data['pinned_time'] ?? null;

        return new self(
            kind: BindingKind::from((string) $data['kind']),
            pinnedAggregateVersion: isset($data['pinned_aggregate_version'])
                ? (int) $data['pinned_aggregate_version']
                : null,
            pinnedTime: is_string($rawTime) && $rawTime !== ''
                ? new DateTimeImmutable($rawTime, new DateTimeZone('UTC'))
                : null,
            metadata: is_array($data['metadata'] ?? null) ? $data['metadata'] : [],
        );
    }

    private function assertLive(): void
    {
        if ($this->pinnedAggregateVersion !== null || $this->pinnedTime !== null) {
            throw new InvalidArgumentException('Live binding must not carry pinned_aggregate_version or pinned_time.');
        }
    }

    private function assertPinnedRevision(): void
    {
        if ($this->pinnedAggregateVersion === null) {
            throw new InvalidArgumentException('PinnedRevision binding requires pinned_aggregate_version.');
        }

        if ($this->pinnedTime !== null) {
            throw new InvalidArgumentException('PinnedRevision binding must not carry pinned_time.');
        }
    }

    private function assertPinnedTime(): void
    {
        if ($this->pinnedTime === null) {
            throw new InvalidArgumentException('PinnedTime binding requires pinned_time.');
        }

        if ($this->pinnedAggregateVersion !== null) {
            throw new InvalidArgumentException('PinnedTime binding must not carry pinned_aggregate_version.');
        }
    }

    private function assertSample(): void
    {
        if ($this->pinnedAggregateVersion !== null || $this->pinnedTime !== null) {
            throw new InvalidArgumentException('Sample binding must not carry pinned_aggregate_version or pinned_time.');
        }

        $sampleId = $this->metadata['sample_id'] ?? null;

        if (! is_string($sampleId) || trim($sampleId) === '') {
            throw new InvalidArgumentException("Sample binding requires metadata['sample_id'] to be a non-empty string.");
        }
    }
}
