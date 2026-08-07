<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Forms\Components\KeyValue;
use Filament\Schemas\Components\Section;

class PartyMetaSection
{
    public static function make(): Section
    {
        return Section::make('Дополнительно')
            ->schema([
                KeyValue::make('meta')
                    ->label('Meta')
                    ->columnSpanFull(),
            ])
            ->collapsible();
    }
}
