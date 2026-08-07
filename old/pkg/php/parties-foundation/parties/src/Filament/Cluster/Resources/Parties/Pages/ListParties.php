<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;

class ListParties extends ListRecords
{
    protected static string $resource = PartyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public static function getEloquentQuery()
    {
        return parent::getEloquentQuery()
            ->with(['personProfile', 'organizationProfile', 'tags']);
    }
}
