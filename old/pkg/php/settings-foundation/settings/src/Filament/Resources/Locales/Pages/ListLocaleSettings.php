<?php

namespace Init\Settings\Filament\Resources\Locales\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Settings\Filament\Resources\Locales\LocaleSettingResource;

class ListLocaleSettings extends ListRecords
{
    protected static string $resource = LocaleSettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
