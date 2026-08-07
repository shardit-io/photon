<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Commands;

use Init\Commerce\Catalog\Aggregates\Product;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class PublishProduct extends Command implements AggregateScopedCommand
{
    public function __construct(
        public readonly string $aggregateId,
        int $expectedAggregateVersion,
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
