<?php

namespace Init\Taxonomy\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;
use Spatie\LaravelData\Optional;

class TaxonomyTermData extends Data
{
    public function __construct(
        public string $id,
        public ?string $parent_id,
        public string $name,
        public string $slug,
        public ?string $description,
        public int $sort_order,

        public TaxonomyTermData|Optional|null $parent,
        #[DataCollectionOf(self::class)]
        public DataCollection|Optional $children,
    ) {}
}
