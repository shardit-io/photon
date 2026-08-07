<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final class ReleasedAggregate
{
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $aggregateId,
    ) {}

    public static function from(string $aggregateType, string $aggregateId): self
    {
        return new self($aggregateType, $aggregateId);
    }
}
