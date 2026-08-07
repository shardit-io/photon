<?php

declare(strict_types=1);

namespace Init\Commerce\Catalog\Support;

use Illuminate\Database\Eloquent\Model;
use Init\Commerce\Catalog\Enums\CatalogInventoryMode;
use Init\Commerce\Catalog\Enums\CatalogItemStatus;
use Init\Commerce\Catalog\Enums\CatalogItemType;
use Init\Commerce\Catalog\Enums\CatalogPricingSource;

final class ProductPayload
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function normalize(array $payload): array
    {
        $normalized = [
            'type' => self::enumValue($payload['type'] ?? CatalogItemType::PRODUCT->value, CatalogItemType::class),
            'status' => self::enumValue($payload['status'] ?? CatalogItemStatus::DRAFT->value, CatalogItemStatus::class),
            'sku' => trim((string) ($payload['sku'] ?? '')),
            'name' => trim((string) ($payload['name'] ?? '')),
            'slug' => trim((string) ($payload['slug'] ?? '')),
            'description' => self::nullableString($payload['description'] ?? null),
            'base_price_amount' => max(0, (int) ($payload['base_price_amount'] ?? 0)),
            'currency' => strtoupper(trim((string) ($payload['currency'] ?? 'KZT'))),
            'manual_price_amount' => self::nullableInt($payload['manual_price_amount'] ?? null),
            'effective_price_amount' => max(0, (int) ($payload['effective_price_amount'] ?? 0)),
            'pricing_source' => self::enumValue($payload['pricing_source'] ?? CatalogPricingSource::BASE->value, CatalogPricingSource::class),
            'inventory_mode' => self::enumValue($payload['inventory_mode'] ?? CatalogInventoryMode::TRACKED->value, CatalogInventoryMode::class),
            'service_duration_minutes' => self::nullablePositiveInt($payload['service_duration_minutes'] ?? null),
            'meta' => is_array($payload['meta'] ?? null) ? $payload['meta'] : [],
        ];

        self::assertRequired($normalized);

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $patch
     * @return array<string, mixed>
     */
    public static function merge(array $base, array $patch): array
    {
        return self::normalize(array_replace($base, $patch));
    }

    /**
     * @return array<string, mixed>
     */
    public static function fromProjection(Model $record): array
    {
        return self::normalize([
            'type' => $record->getAttribute('type'),
            'status' => $record->getAttribute('status'),
            'sku' => $record->getAttribute('sku'),
            'name' => $record->getAttribute('name'),
            'slug' => $record->getAttribute('slug'),
            'description' => $record->getAttribute('description'),
            'base_price_amount' => $record->getAttribute('base_price_amount'),
            'currency' => $record->getAttribute('currency'),
            'manual_price_amount' => $record->getAttribute('manual_price_amount'),
            'effective_price_amount' => $record->getAttribute('effective_price_amount'),
            'pricing_source' => $record->getAttribute('pricing_source'),
            'inventory_mode' => $record->getAttribute('inventory_mode'),
            'service_duration_minutes' => $record->getAttribute('service_duration_minutes'),
            'meta' => $record->getAttribute('meta'),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function projectionAttributes(array $payload): array
    {
        $payload = self::normalize($payload);

        return [
            'type' => $payload['type'],
            'status' => $payload['status'],
            'sku' => $payload['sku'],
            'name' => $payload['name'],
            'slug' => $payload['slug'],
            'description' => $payload['description'],
            'base_price_amount' => $payload['base_price_amount'],
            'currency' => $payload['currency'],
            'manual_price_amount' => $payload['manual_price_amount'],
            'effective_price_amount' => $payload['effective_price_amount'],
            'pricing_source' => $payload['pricing_source'],
            'inventory_mode' => $payload['inventory_mode'],
            'service_duration_minutes' => $payload['service_duration_minutes'],
            'meta' => $payload['meta'],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function priceSnapshot(array $payload): array
    {
        $payload = self::normalize($payload);

        return [
            'base_price_amount' => $payload['base_price_amount'],
            'manual_price_amount' => $payload['manual_price_amount'],
            'effective_price_amount' => $payload['effective_price_amount'],
            'currency' => $payload['currency'],
            'pricing_source' => $payload['pricing_source'],
        ];
    }

    private static function enumValue(mixed $value, string $enumClass): string
    {
        if ($value instanceof $enumClass) {
            return $value->value;
        }

        return $enumClass::from((string) $value)->value;
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $string = trim((string) $value);

        return $string === '' ? null : $string;
    }

    private static function nullableInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(0, (int) $value);
    }

    private static function nullablePositiveInt(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return max(1, (int) $value);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function assertRequired(array $payload): void
    {
        foreach (['sku', 'name', 'slug', 'currency'] as $field) {
            if (! is_string($payload[$field]) || trim($payload[$field]) === '') {
                throw new \InvalidArgumentException(sprintf('Product payload field [%s] is required.', $field));
            }
        }
    }
}
