<?php

declare(strict_types=1);

namespace Init\Publication\Commands;

use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\DefersExpectedVersionCheck;
use Init\Publication\Aggregates\Publication;

final class ResolvePublicationDraftConflict extends Command implements AggregateScopedCommand, DefersExpectedVersionCheck
{
    /**
     * @param  array<string, string>  $fieldSelections
     */
    public function __construct(
        public readonly string $aggregateId,
        public readonly array $fieldSelections,
        int $expectedAggregateVersion,
    ) {
        parent::__construct($expectedAggregateVersion);
    }

    public function aggregateType(): string
    {
        return Publication::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }
}
