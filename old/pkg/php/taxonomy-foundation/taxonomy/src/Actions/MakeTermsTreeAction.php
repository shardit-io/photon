<?php

namespace Init\Taxonomy\Actions;

use Illuminate\Support\Collection;
use Init\Taxonomy\Data\TaxonomyTermData;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Optional;

class MakeTermsTreeAction
{
    public function byTaxonomyCode(string $taxonomyCode, ?int $maxDepth = null)
    {
        $taxonomy = Taxonomy::query()
            ->withTranslation()
            ->whereCode($taxonomyCode)
            ->first();

        if (! $taxonomy) {
            return collect();
        }

        return $this->execute($taxonomy->id, $maxDepth);
    }

    public function execute(string $taxonomyId, ?int $maxDepth = null): Collection
    {
        $treeTerms = TaxonomyTerm::query()
            ->withTranslation()
            ->where('taxonomy_id', $taxonomyId)
            ->defaultOrder()
            ->get()
            ->toTree();

        if ($maxDepth !== null) {
            $this->limitDepth($treeTerms, $maxDepth);
        }

        return $treeTerms->map(fn(TaxonomyTerm $term) => $this->mapTerm($term));
    }

    protected function limitDepth(Collection $terms, int $maxDepth, int $currentDepth = 1): void
    {
        foreach ($terms as $term) {
            if ($currentDepth >= $maxDepth) {
                $term->setRelation('children', collect());
                continue;
            }

            $children = $term->children;

            if ($children && $children->isNotEmpty()) {
                $this->limitDepth($children, $maxDepth, $currentDepth + 1);
            }
        }
    }

    protected function mapTerm(TaxonomyTerm $term): TaxonomyTermData
    {
        $children = $term->relationLoaded('children')
            ? $term->children->map(fn(TaxonomyTerm $child) => $this->mapTerm($child))
            : [];

        return new TaxonomyTermData(
            id: $term->id,
            parent_id: $term->parent_id,
            name: $term->name,
            slug: $term->slug,
            description: $term->description,
            sort_order: $term->sort_order ?? 0,
            parent: Optional::create(),
            children: new DataCollection(TaxonomyTermData::class, $children),
        );
    }
}
