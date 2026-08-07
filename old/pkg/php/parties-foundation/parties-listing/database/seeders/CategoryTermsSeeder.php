<?php

namespace Init\Parties\Listing\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Init\Core\Support\Assert;
use Init\Parties\Listing\Enums\PartyListingTaxonomy;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;

class CategoryTermsSeeder extends Seeder
{
    public function run(): void
    {
        $taxonomy = Taxonomy::updateOrCreate(
            ['code' => PartyListingTaxonomy::CATEGORIES->value],
            ['name' => 'Категории']
        );

        $class = config('parties-listing.category_taxonomy_data_provider');
        if (! $class) {
            return;
        }

        $items = Assert::ensureIsA($class, CategorySeederDataProvider::class)::getData();

        $this->seedTerms(
            taxonomy: $taxonomy,
            items: $items,
            parentId: null,
        );
    }

    /**
     * @param array<int, array{
     *     data: array<string, mixed>,
     *     children?: array<int, array{
     *         data: array<string, mixed>,
     *         children?: array
     *     }>
     * }> $items
     */
    protected function seedTerms(Taxonomy $taxonomy, array $items, ?string $parentId = null): void
    {
        $sortOrder = 10;

        foreach ($items as $item) {
            $data = $item['data'] ?? [];
            $children = $item['children'] ?? [];

            $name = $data['name'] ?? null;
            if (! is_string($name) || $name === '') {
                continue;
            }

            $slug = $data['slug'] ?? Str::slug($name);
            $currentSortOrder = $data['sort_order'] ?? $sortOrder;

            $termModel = new TaxonomyTerm();

            $payload = array_merge(
                Arr::only($data, $termModel->getFillable()),
                [
                    'taxonomy_id' => $taxonomy->id,
                    'parent_id' => $parentId,
                    'slug' => $slug,
                    'sort_order' => $currentSortOrder,
                ]
            );

            $term = TaxonomyTerm::updateOrCreate(
                [
                    'taxonomy_id' => $taxonomy->id,
                    'parent_id' => $parentId,
                    'slug' => $slug,
                ],
                $payload
            );

            if (is_array($children) && $children !== []) {
                $this->seedTerms(
                    taxonomy: $taxonomy,
                    items: $children,
                    parentId: $term->id,
                );
            }

            $sortOrder += 10;
        }
    }
}
