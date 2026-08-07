<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Commands;

use Init\Commerce\Catalog\Aggregates\Product;
use Init\Photon\VersionedState\AggregateScopedCommand;
use Init\Photon\VersionedState\Command;

final class AdjustProductInventory extends Command implements AggregateScopedCommand
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $aggregateId,
        public readonly string $warehouseId,
        public readonly int $quantityDelta,
        public readonly ?string $note,
        public readonly array $meta = [],
        int $expectedAggregateVersion = 0,
    ) {
        if ($this->quantityDelta === 0) {
            throw new \InvalidArgumentException('Inventory adjustments must change the quantity.');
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
