<?php

namespace Init\PublicationSeo\Filament\Resources\Publications\Components;

use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Init\Publication\Models\Publication;
use Init\Seo\Filament\Components\SeoMetaSchema;

class PublicationSeoSection
{
    public static function make(): Section
    {
        return Section::make('SEO')
            ->schema([
                SeoMetaSchema::make(
                    'seoMeta',
                    Publication::class,
                    function ($record, Get $get): array {
                        $entityCode = $record instanceof Publication
                            ? $record->entity_code
                            : null;
                        $entityCode ??= filled($get('../entity_code')) ? (string) $get('../entity_code') : null;
                        $entityCode ??= filled($get('entity_code')) ? (string) $get('entity_code') : null;

                        return filled($entityCode)
                            ? ['entity_code' => (string) $entityCode]
                            : [];
                    },
                ),
            ])
            ->collapsible()
            ->collapsed()
            ->columnSpanFull();
    }
}
