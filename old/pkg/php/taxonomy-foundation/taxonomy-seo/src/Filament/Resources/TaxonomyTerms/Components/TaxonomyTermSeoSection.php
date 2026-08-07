<?php

namespace Init\TaxonomySeo\Filament\Resources\TaxonomyTerms\Components;

use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Init\Seo\Filament\Components\SeoMetaSchema;
use Init\Taxonomy\Models\Taxonomy;
use Init\Taxonomy\Models\TaxonomyTerm;

class TaxonomyTermSeoSection
{
    public static function make(): Section
    {
        return Section::make('SEO')
            ->schema([
                SeoMetaSchema::make(
                    'seoMeta',
                    TaxonomyTerm::class,
                    function ($record, Get $get): array {
                        $taxonomyCode = null;

                        if ($record instanceof TaxonomyTerm) {
                            $taxonomyCode = $record->relationLoaded('taxonomy')
                                ? $record->taxonomy?->code
                                : null;

                            $taxonomyCode ??= $record->taxonomy()->value('code');
                        }

                        if (! filled($taxonomyCode)) {
                            $taxonomyId = $get('../taxonomy_id');
                            $taxonomyId ??= $get('taxonomy_id');

                            if (filled($taxonomyId)) {
                                $taxonomyCode = Taxonomy::query()
                                    ->whereKey((string) $taxonomyId)
                                    ->value('code');
                            }
                        }

                        return filled($taxonomyCode)
                            ? ['taxonomy_code' => (string) $taxonomyCode]
                            : [];
                    },
                ),
            ])
            ->collapsible()
            ->collapsed()
            ->columnSpanFull();
    }
}
