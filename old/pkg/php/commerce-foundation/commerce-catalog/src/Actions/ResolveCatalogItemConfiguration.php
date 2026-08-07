<?php

namespace Init\Commerce\Catalog\Actions;

use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Init\Commerce\Catalog\Enums\CatalogOptionGroupSelectionMode;
use Init\Commerce\Catalog\Models\CatalogItem;
use Init\Commerce\Catalog\Models\CatalogOption;
use Init\Commerce\Catalog\Models\CatalogOptionGroup;
use Init\Commerce\Catalog\Models\CatalogVariant;

class ResolveCatalogItemConfiguration
{
    /**
     * @return array{
     *     catalog_item: CatalogItem,
     *     configuration_hash: string,
     *     configuration_snapshot: array<string, mixed>,
     *     unit_adjustment_amount: int,
     *     service_duration_minutes: int|null
     * }
     */
    public function execute(CatalogItem $catalogItem, ?array $configuration = null): array
    {
        $configuration = $configuration ?? [];

        $catalogItem->loadMissing([
            'variantLinks.variantCatalogItem',
            'optionGroups.options',
        ]);

        $variant = $this->resolveVariant($catalogItem, $configuration);
        $resolvedCatalogItem = $variant?->variantCatalogItem ?? $catalogItem;

        $selectedOptions = $this->resolveOptions($catalogItem, $configuration);
        $unitAdjustmentAmount = $selectedOptions->sum('price_adjustment_amount');
        $serviceDurationMinutes = $this->resolveServiceDurationMinutes($resolvedCatalogItem, $selectedOptions);

        $knownKeys = ['variant_id', 'option_ids'];
        $extra = Arr::except($configuration, $knownKeys);

        $snapshot = array_filter([
            'parent_catalog_item_id' => (string) $catalogItem->getKey(),
            'resolved_catalog_item_id' => (string) $resolvedCatalogItem->getKey(),
            'variant' => $variant ? [
                'id' => (string) $variant->variant_catalog_item_id,
                'link_id' => (string) $variant->getKey(),
                'code' => $variant->code,
                'name' => $variant->name,
                'attribute_snapshot' => $variant->attribute_snapshot,
            ] : null,
            'options' => $selectedOptions
                ->map(fn (CatalogOption $option): array => [
                    'id' => (string) $option->getKey(),
                    'group_id' => (string) $option->option_group_id,
                    'group_code' => $option->optionGroup?->code,
                    'code' => $option->code,
                    'name' => $option->name,
                    'sku' => $option->sku,
                    'price_adjustment_amount' => (int) $option->price_adjustment_amount,
                    'duration_adjustment_minutes' => (int) $option->duration_adjustment_minutes,
                ])
                ->values()
                ->all(),
            'extra' => blank($extra) ? null : $extra,
        ], fn (mixed $value): bool => $value !== null);

        return [
            'catalog_item' => $resolvedCatalogItem,
            'configuration_hash' => sha1(json_encode($this->normalizeForHash($snapshot), JSON_THROW_ON_ERROR)),
            'configuration_snapshot' => $snapshot,
            'unit_adjustment_amount' => (int) $unitAdjustmentAmount,
            'service_duration_minutes' => $serviceDurationMinutes,
        ];
    }

    private function resolveVariant(CatalogItem $catalogItem, array $configuration): ?CatalogVariant
    {
        $variantId = Arr::get($configuration, 'variant_id');

        if (! is_string($variantId) || $variantId === '') {
            return $catalogItem->variantLinks->firstWhere('is_default', true);
        }

        $variant = $catalogItem->variantLinks
            ->first(fn (CatalogVariant $candidate): bool => (string) $candidate->variant_catalog_item_id === $variantId);

        if ($variant instanceof CatalogVariant) {
            return $variant;
        }

        throw ValidationException::withMessages([
            'variant_id' => ['Selected catalog variant is not available for this item.'],
        ]);
    }

    /**
     * @return Collection<int, CatalogOption>
     */
    private function resolveOptions(CatalogItem $catalogItem, array $configuration): Collection
    {
        $rawOptionIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $value): ?string => is_string($value) && $value !== '' ? $value : null, (array) Arr::get($configuration, 'option_ids', [])),
        )));

        $selectedOptions = $catalogItem->optionGroups
            ->flatMap(fn (CatalogOptionGroup $group) => $group->options)
            ->filter(fn (CatalogOption $option): bool => in_array((string) $option->getKey(), $rawOptionIds, true))
            ->values();

        if (count($rawOptionIds) !== $selectedOptions->count()) {
            throw ValidationException::withMessages([
                'option_ids' => ['Selected catalog option is not available for this item.'],
            ]);
        }

        foreach ($catalogItem->optionGroups as $group) {
            $groupSelections = $selectedOptions
                ->filter(fn (CatalogOption $option): bool => $option->option_group_id === $group->getKey())
                ->values();

            $selectedCount = $groupSelections->count();
            $minSelectable = $group->is_required
                ? max(1, (int) $group->min_selectable)
                : (int) $group->min_selectable;

            if ($selectedCount < $minSelectable) {
                throw ValidationException::withMessages([
                    'option_ids' => ["At least {$minSelectable} option(s) must be selected for group {$group->name}."],
                ]);
            }

            if ($group->selection_mode === CatalogOptionGroupSelectionMode::SINGLE && $selectedCount > 1) {
                throw ValidationException::withMessages([
                    'option_ids' => ["Only one option may be selected for group {$group->name}."],
                ]);
            }

            if ($group->max_selectable !== null && $selectedCount > (int) $group->max_selectable) {
                throw ValidationException::withMessages([
                    'option_ids' => ["No more than {$group->max_selectable} option(s) may be selected for group {$group->name}."],
                ]);
            }
        }

        return $selectedOptions;
    }

    /**
     * @param  Collection<int, CatalogOption>  $selectedOptions
     */
    private function resolveServiceDurationMinutes(CatalogItem $catalogItem, Collection $selectedOptions): ?int
    {
        $baseDuration = $catalogItem->service_duration_minutes;

        if ($baseDuration === null && $selectedOptions->sum('duration_adjustment_minutes') === 0) {
            return null;
        }

        return max(0, (int) $baseDuration + (int) $selectedOptions->sum('duration_adjustment_minutes'));
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeForHash(array $snapshot): array
    {
        $snapshot['options'] = collect((array) ($snapshot['options'] ?? []))
            ->sortBy('id')
            ->values()
            ->all();

        if (isset($snapshot['extra']) && is_array($snapshot['extra'])) {
            ksort($snapshot['extra']);
        }

        return $snapshot;
    }
}
