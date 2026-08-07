<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\Schemas;

use Filament\Schemas\Schema;
use Init\Seo\Filament\Components\SeoMetaSchema;

class SeoMetaResourceTemplateForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                SeoMetaSchema::resourceTemplateHeaderSection(),
                ...SeoMetaSchema::templateSections(includeTemplateSelector: false),
            ]);
    }
}
