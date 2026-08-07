<?php

declare(strict_types=1);

namespace Init\Settings\Commands;

use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;
use Init\Settings\Aggregates\Settings;

final class SaveSettings extends Command implements AggregateScopedCommand
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $aggregateId,
        public readonly array $payload,
        ?int $expectedAggregateVersion,
    ) {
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
