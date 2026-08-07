<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Commands;

use Init\Commerce\Catalog\Aggregates\Product;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class CorrectProductEvent extends Command implements AggregateScopedCommand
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
            throw new \InvalidArgumentException('CorrectProductEvent requires a non-empty reason.');
        }

        parent::__construct($expectedAggregateVersion);
    }

    public function aggregateType(): string
    {
        return Product::TYPE;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }
}
