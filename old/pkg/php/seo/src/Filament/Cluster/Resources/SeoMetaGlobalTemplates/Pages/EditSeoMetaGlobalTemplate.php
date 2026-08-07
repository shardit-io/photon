<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Seo\Filament\Cluster\Resources\SeoMetaGlobalTemplates\SeoMetaGlobalTemplateResource;

class EditSeoMetaGlobalTemplate extends EditRecord
{
    protected static string $resource = SeoMetaGlobalTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
