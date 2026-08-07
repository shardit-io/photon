<?php

declare(strict_types=1);

namespace Init\Commerce\Order\Actions;

use Init\Commerce\Order\Enums\OrderStatus;
use Init\Commerce\Order\Models\Order;

final class CancelOrder
{
    public function execute(Order|string $order, ?string $reason = null): Order
    {
        $resolved = $order instanceof Order
            ? $order
            : Order::query()->findOrFail((string) $order);

        $meta = is_array($resolved->meta) ? $resolved->meta : [];

        if (is_string($reason) && trim($reason) !== '') {
            $meta['cancellation_reason'] = trim($reason);
        }

        $resolved->forceFill([
            'status' => OrderStatus::CANCELLED,
            'cancelled_at' => now(),
            'meta' => $meta,
        ])->save();

        return $resolved->fresh('items');
    }
}
