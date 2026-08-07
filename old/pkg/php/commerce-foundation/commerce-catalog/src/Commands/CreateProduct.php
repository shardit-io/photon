<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Commands;

use Init\Commerce\Catalog\Aggregates\Product;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class CreateProduct extends Command implements AggregateScopedCommand
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly string $aggregateId,
        public readonly array $payload,
        int $expectedAggregateVersion = 0,
    ) {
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
