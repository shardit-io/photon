<?php

declare(strict_types=1);

namespace Init\Commerce\Stock\Actions;

use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Order\Models\Order;
use Init\Commerce\Stock\Models\StockMovement;
use Init\Commerce\Stock\Models\Warehouse;

final class ReleaseStockForOrder
{
    /**
     * @param  array<string, mixed>  $meta
     * @return list<StockMovement>
     */
    public function execute(
        Order|string $order,
        Warehouse|string|null $warehouse = null,
        array $meta = [],
    ): array {
        $resolved = $order instanceof Order
            ? $order->loadMissing('items')
            : Order::query()->with('items')->findOrFail((string) $order);

        $warehouse = $warehouse instanceof Warehouse
            ? $warehouse
            : Warehouse::query()
                ->when($warehouse, fn ($query) => $query->whereKey($warehouse), fn ($query) => $query->default())
                ->firstOrFail();

        $movements = [];

        foreach ($resolved->items as $item) {
            if (! (bool) data_get($item->catalog_snapshot, 'tracked', false)) {
                continue;
            }

            $catalogItemType = $item->catalog_item_type;

            if (! is_string($catalogItemType) || ! class_exists($catalogItemType)) {
                throw new \RuntimeException('Tracked order item references an unavailable catalog item type.');
            }

            $catalogItem = $catalogItemType::query()->find($item->catalog_item_id);

            if (! $catalogItem instanceof CatalogItem) {
                throw new \RuntimeException('Tracked order item references a missing catalog item.');
            }

            $movements[] = app(ReleaseStock::class)->execute(
                catalogItem: $catalogItem,
                quantity: (int) $item->quantity,
                warehouse: $warehouse,
                referenceType: $resolved->getMorphClass(),
                referenceId: (string) $resolved->getKey(),
                meta: [
                    ...$meta,
                    'order_item_id' => (string) $item->getKey(),
                    'order_number' => $resolved->number,
                ],
            );
        }

        return $movements;
    }
}
