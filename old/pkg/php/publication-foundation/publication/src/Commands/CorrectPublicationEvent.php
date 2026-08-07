<?php

declare(strict_types=1);

namespace Init\Publication\Commands;

use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\DefersExpectedVersionCheck;
use Init\Publication\Aggregates\Publication;

final class CorrectPublicationEvent extends Command implements AggregateScopedCommand, DefersExpectedVersionCheck
{
    /**
     * @param  array<string, mixed>  $replacementPayload
     */
    public function __construct(
        public readonly string $aggregateId,
        public readonly string $correctedEventId,
        public readonly array $replacementPayload,
        public readonly string $reason,
        int $expectedAggregateVersion,
    ) {
        if (trim($this->reason) === '') {
            throw new \InvalidArgumentException('CorrectPublicationEvent requires a non-empty reason.');
        }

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
