<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoPages\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Seo\Filament\Cluster\Resources\SeoPages\SeoPageResource;

class EditSeoPage extends EditRecord
{
    protected static string $resource = SeoPageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
