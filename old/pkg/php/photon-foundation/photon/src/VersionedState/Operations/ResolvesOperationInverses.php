<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\Event;

interface ResolvesOperationInverses
{
    public function supports(string $aggregateType, Event $event): bool;

    /**
     * @return list<InverseEventDescriptor>
     */
    public function describe(
        string $aggregateType,
        string $aggregateId,
        Event $event,
        ?Aggregate $before,
        int $sourceAggregateVersion,
    ): array;
}
