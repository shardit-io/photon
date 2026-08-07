<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

interface ValidatesAggregateId
{
    public static function assertAggregateId(string $aggregateId): void;
}
