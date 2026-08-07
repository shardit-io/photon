<?php

declare(strict_types=1);

namespace Init\Settings\Commands;

use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Photon\VersionedState\DefersExpectedVersionCheck;
use Init\Settings\Aggregates\Settings;

final class CorrectSettingsEvent extends Command implements AggregateScopedCommand, DefersExpectedVersionCheck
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
            throw new \InvalidArgumentException('CorrectSettingsEvent requires a non-empty reason.');
        }

        parent::__construct($expectedAggregateVersion);
    }

    public function aggregateType(): string
    {
        return Settings::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }
}
