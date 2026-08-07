<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates\Schemas;

use Filament\Schemas\Schema;
use Init\Seo\Filament\Components\SeoMetaSchema;

class SeoMetaGlobalTemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                SeoMetaSchema::globalTemplateHeaderSection(),
                ...SeoMetaSchema::templateSections(includeTemplateSelector: false),
            ]);
    }
}
