<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Support;

use Init\Commerce\Catalog\Actions\CalculateCatalogItemPublicPrice;
use Init\Commerce\Catalog\Models\CatalogItem;

final class ProductPriceResolver
{
    public function __construct(
        private readonly CalculateCatalogItemPublicPrice $calculator,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function resolve(array $payload): array
    {
        $payload = ProductPayload::normalize($payload);

        $catalogItem = new CatalogItem;
        $catalogItem->forceFill(ProductPayload::projectionAttributes($payload));

        $quote = $this->calculator->execute($catalogItem);

        return ProductPayload::normalize([
            ...$payload,
            'effective_price_amount' => $quote->publicAmount,
            'pricing_source' => $quote->source,
        ]);
    }
}
