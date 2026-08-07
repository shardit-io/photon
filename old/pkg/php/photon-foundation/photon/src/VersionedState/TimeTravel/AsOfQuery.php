<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\TimeTravel;

use DateTimeImmutable;
use Init\Photon\VersionedState\Aggregate;

final class AsOfQuery
{
    public function __construct(
        private readonly AggregateReconstitutor $reconstitutor,
    ) {}

    public function find(string $aggregateType, string $aggregateId, DateTimeImmutable $timestamp): ?Aggregate
    {
        return $this->reconstitutor->findAt($aggregateType, $aggregateId, $timestamp);
    }
}
