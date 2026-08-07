<?php

use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Enums\CatalogPriceMarkupType;
use Init\Commerce\Catalog\Enums\CatalogPricingSource;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Catalog\Models\CatalogPriceRule;

it('calculates rule-based public price and supports manual override', function () {
    CatalogPriceRule::query()->create([
        'name' => 'Products 0-5000',
        'is_active' => true,
        'priority' => 100,
        'item_type' => CatalogItemType::PRODUCT,
        'currency' => 'KZT',
        'min_base_price_amount' => 0,
        'max_base_price_amount' => 5000,
        'markup_type' => CatalogPriceMarkupType::PERCENTAGE,
        'markup_value' => 5000,
    ]);

    $productId = createCatalogProduct(catalogProductPayload([
        'sku' => 'PHONE-TEST-001',
        'name' => 'Phone Test',
        'slug' => 'phone-test',
        'base_price_amount' => 1000,
    ]));

    $item = CatalogItem::query()->findOrFail($productId);

    expect($item->pricing_source)->toBe(CatalogPricingSource::RULE)
        ->and($item->effective_price_amount)->toBe(1500)
        ->and($item->draft_aggregate_version)->toBe(1);

    saveCatalogProductDraft($productId, [
        'manual_price_amount' => 2100,
    ], 1);

    expect($item->fresh()->pricing_source)->toBe(CatalogPricingSource::MANUAL)
        ->and($item->fresh()->effective_price_amount)->toBe(2100)
        ->and($item->fresh()->draft_aggregate_version)->toBe(2);
});
