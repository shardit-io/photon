<?php

namespace Init\Commerce\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Enums\CatalogPriceMarkupType;
use Init\Commerce\Catalog\Models\CatalogPriceRule;

class DemoCatalogPriceRuleSeeder extends Seeder
{
    public function run(): void
    {
        $rules = [
            [
                'name' => 'KZT 0-1000',
                'priority' => 300,
                'item_type' => null,
                'currency' => 'KZT',
                'min_base_price_amount' => 0,
                'max_base_price_amount' => 1000,
                'markup_type' => CatalogPriceMarkupType::PERCENTAGE,
                'markup_value' => 5000,
            ],
            [
                'name' => 'KZT 1001-50000',
                'priority' => 200,
                'item_type' => null,
                'currency' => 'KZT',
                'min_base_price_amount' => 1001,
                'max_base_price_amount' => 50000,
                'markup_type' => CatalogPriceMarkupType::PERCENTAGE,
                'markup_value' => 2500,
            ],
            [
                'name' => 'Services premium',
                'priority' => 250,
                'item_type' => CatalogItemType::SERVICE,
                'currency' => 'KZT',
                'min_base_price_amount' => 0,
                'max_base_price_amount' => null,
                'markup_type' => CatalogPriceMarkupType::PERCENTAGE,
                'markup_value' => 1500,
            ],
        ];

        foreach ($rules as $rule) {
            CatalogPriceRule::query()->updateOrCreate(
                ['name' => $rule['name']],
                $rule,
            );
        }
    }
}
