<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\SeoMetaResourceTemplateResource;

class ListSeoMetaResourceTemplates extends ListRecords
{
    protected static string $resource = SeoMetaResourceTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
