<?php

namespace Init\Commerce\Catalog\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Init\Commerce\Catalog\Enums\CatalogInventoryMode;
use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Photon\VersionedState\ProjectorContext;

class DemoCatalogItemSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            [
                'sku' => 'PHONE-001',
                'type' => CatalogItemType::PRODUCT,
                'status' => CatalogItemStatus::ACTIVE,
                'inventory_mode' => CatalogInventoryMode::TRACKED,
                'name' => 'Demo Smartphone',
                'slug' => 'demo-smartphone',
                'description' => 'Тестовый товар для проверки каталога и заказов.',
                'base_price_amount' => 80000,
                'currency' => 'KZT',
                'manual_price_amount' => null,
            ],
            [
                'sku' => 'CONSULT-001',
                'type' => CatalogItemType::SERVICE,
                'status' => CatalogItemStatus::ACTIVE,
                'inventory_mode' => CatalogInventoryMode::UNTRACKED,
                'name' => 'Demo Consultation',
                'slug' => 'demo-consultation',
                'description' => 'Тестовая услуга для проверки mixed catalog.',
                'base_price_amount' => 15000,
                'currency' => 'KZT',
                'manual_price_amount' => 19990,
                'service_duration_minutes' => 60,
            ],
            [
                'sku' => 'HEADSET-001',
                'type' => CatalogItemType::PRODUCT,
                'status' => CatalogItemStatus::ACTIVE,
                'inventory_mode' => CatalogInventoryMode::TRACKED,
                'name' => 'Demo Headset',
                'slug' => 'demo-headset',
                'description' => 'Тестовый аксессуар с rule-based pricing.',
                'base_price_amount' => 9900,
                'currency' => 'KZT',
                'manual_price_amount' => null,
            ],
        ];

        app(ProjectorContext::class)->applying(function () use ($items): void {
            foreach ($items as $item) {
                $model = CatalogItem::query()->firstOrNew(['sku' => $item['sku']]);
                if (! $model->exists) {
                    $model->id = (string) Str::uuid();
                }
                $model->fill($item)->save();
            }
        });
    }
}
