<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Inspection;

interface InspectableAggregateState
{
    /**
     * @return array<string, mixed>
     */
    public function toInspectionState(): array;
}
