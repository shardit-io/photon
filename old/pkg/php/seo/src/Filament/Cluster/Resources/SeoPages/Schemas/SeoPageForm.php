<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoPages\Schemas;

use Filament\Schemas\Schema;
use Init\Seo\Filament\Components\SeoMetaSchema;
use Init\Seo\Models\SeoPage;

class SeoPageForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                SeoMetaSchema::seoPageHeaderSection(),
                SeoMetaSchema::make('seoMeta', SeoPage::class),
            ]);
    }
}
