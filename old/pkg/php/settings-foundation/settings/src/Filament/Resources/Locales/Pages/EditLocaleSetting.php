<?php

namespace Init\Settings\Filament\Resources\Locales\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Init\Settings\Filament\Resources\Locales\LocaleSettingResource;

class EditLocaleSetting extends EditRecord
{
    protected static string $resource = LocaleSettingResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
