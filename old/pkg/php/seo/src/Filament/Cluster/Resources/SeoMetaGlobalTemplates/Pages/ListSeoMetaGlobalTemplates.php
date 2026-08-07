<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates\SeoMetaGlobalTemplateResource;

class ListSeoMetaGlobalTemplates extends ListRecords
{
    protected static string $resource = SeoMetaGlobalTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
