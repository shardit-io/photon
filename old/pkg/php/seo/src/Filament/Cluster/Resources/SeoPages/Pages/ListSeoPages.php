<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoPages\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Seo\Filament\Cluster\Resources\SeoPages\SeoPageResource;

class ListSeoPages extends ListRecords
{
    protected static string $resource = SeoPageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
