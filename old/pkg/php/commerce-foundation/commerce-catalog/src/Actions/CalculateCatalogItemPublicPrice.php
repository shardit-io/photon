<?php

namespace Init\Commerce\Catalog\Actions;

use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Catalog\Models\CatalogPriceRule;
use Init\Commerce\Catalog\Support\CatalogPriceQuote;

class CalculateCatalogItemPublicPrice
{
    public function execute(CatalogItem $catalogItem): CatalogPriceQuote
    {
        $baseAmount = (int) $catalogItem->base_price_amount;
        $currency = (string) $catalogItem->currency;

        if ($catalogItem->manual_price_amount !== null) {
            return new CatalogPriceQuote(
                currency: $currency,
                baseAmount: $baseAmount,
                publicAmount: (int) $catalogItem->manual_price_amount,
                marginAmount: (int) $catalogItem->manual_price_amount - $baseAmount,
                source: 'manual',
                appliedRuleId: null,
            );
        }

        $rule = CatalogPriceRule::query()
            ->active()
            ->where(function ($query) use ($currency): void {
                $query
                    ->whereNull('currency')
                    ->orWhere('currency', $currency);
            })
            ->where(function ($query) use ($catalogItem): void {
                $query
                    ->whereNull('item_type')
                    ->orWhere('item_type', $catalogItem->type->value);
            })
            ->where(function ($query) use ($baseAmount): void {
                $query
                    ->whereNull('min_base_price_amount')
                    ->orWhere('min_base_price_amount', '<=', $baseAmount);
            })
            ->where(function ($query) use ($baseAmount): void {
                $query
                    ->whereNull('max_base_price_amount')
                    ->orWhere('max_base_price_amount', '>=', $baseAmount);
            })
            ->ordered()
            ->first();

        if (! $rule instanceof CatalogPriceRule) {
            return new CatalogPriceQuote(
                currency: $currency,
                baseAmount: $baseAmount,
                publicAmount: $baseAmount,
                marginAmount: 0,
                source: 'base',
                appliedRuleId: null,
            );
        }

        $marginAmount = $rule->calculateMarginAmount($baseAmount);

        return new CatalogPriceQuote(
            currency: $currency,
            baseAmount: $baseAmount,
            publicAmount: $baseAmount + $marginAmount,
            marginAmount: $marginAmount,
            source: 'rule',
            appliedRuleId: (string) $rule->getKey(),
        );
    }
}
