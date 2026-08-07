<?php

namespace Init\TaxonomyVectorIndexing\Support;

class TaxonomyVectorIndexingConfig
{
    public function termsCollection(): string
    {
        return (string) config('taxonomy-vector-indexing.collections.terms', 'taxonomy_terms');
    }

    public function termDescriptionClip(): int
    {
        return max(0, (int) config('taxonomy-vector-indexing.text.term_description_clip', 500));
    }

    public function termChildrenNamesClip(): int
    {
        return max(0, (int) config('taxonomy-vector-indexing.text.term_children_names_clip', 500));
    }
}
