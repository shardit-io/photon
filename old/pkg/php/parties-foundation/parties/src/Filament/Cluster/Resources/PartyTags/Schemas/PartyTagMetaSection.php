<?php

namespace Init\Parties\Filament\Cluster\Resources\PartyTags\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Schemas\Components\Section;

class PartyTagMetaSection
{
    public static function make(): Section
    {
        return Section::make('Дополнительно')
            ->schema([
                KeyValue::make('meta')
                    ->label('Meta'),
            ])
            ->collapsible();
    }
}
