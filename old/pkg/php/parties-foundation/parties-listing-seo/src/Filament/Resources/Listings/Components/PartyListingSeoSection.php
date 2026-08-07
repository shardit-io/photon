<?php

namespace Init\Parties\Listing\Seo\Filament\Resources\Listings\Components;

use Filament\Schemas\Components\Section;
use Init\Parties\Listing\Models\PartyListing;
use Init\Seo\Filament\Components\SeoMetaSchema;

class PartyListingSeoSection
{
    public static function make(): Section
    {
        return Section::make('SEO')
            ->schema([
                SeoMetaSchema::make('seoMeta', PartyListing::class),
            ])
            ->collapsible()
            ->collapsed()
            ->columnSpanFull();
    }
}
