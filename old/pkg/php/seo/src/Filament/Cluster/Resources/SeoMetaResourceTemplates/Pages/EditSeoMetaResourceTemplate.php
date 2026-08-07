<?php

namespace Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Seo\Filament\Cluster\Resources\SeoMetaResourceTemplates\SeoMetaResourceTemplateResource;

class EditSeoMetaResourceTemplate extends EditRecord
{
    protected static string $resource = SeoMetaResourceTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
