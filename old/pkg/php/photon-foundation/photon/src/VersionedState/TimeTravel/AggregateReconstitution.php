<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\TimeTravel;

use Init\Photon\VersionedState\Aggregate;
use Init\Photon\VersionedState\StoredEventEnvelope;

final readonly class AggregateReconstitution
{
    /**
     * @param  list<StoredEventEnvelope>  $history
     * @param  list<StoredEventEnvelope>  $replayedHistory
     */
    public function __construct(
        public Aggregate $aggregate,
        public array $history,
        public array $replayedHistory,
        public int $maxAggregateVersion,
    ) {}
}
