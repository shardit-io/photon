<?php

namespace Init\Publication\Actions;

use Illuminate\Support\Facades\Schema;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Taxonomy\Models\Taxonomy;

class SyncPublicationTaxonomiesAction
{
    public function handle(): void
    {
        if (! Schema::hasTable('taxonomies')) {
            return;
        }

        foreach (PublicationEntityRegistry::all() as $entity) {
            Taxonomy::updateOrCreate(
                ['code' => $entity['category_taxonomy_code']],
                ['name' => $entity['category_taxonomy_name']]
            );

            Taxonomy::updateOrCreate(
                ['code' => $entity['tag_taxonomy_code']],
                ['name' => $entity['tag_taxonomy_name']]
            );
        }
    }
}
