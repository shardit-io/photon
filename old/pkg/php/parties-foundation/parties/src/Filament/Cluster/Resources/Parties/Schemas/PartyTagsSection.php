<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Builder;
use Init\Parties\Models\PartyTag;

class PartyTagsSection
{
    public static function make(): Section
    {
        return Section::make('Теги')
            ->schema([
                Select::make('tags')
                    ->label('Теги стороны')
                    ->relationship(
                        'tags',
                        'name',
                        fn (Builder $query): Builder => $query->select([
                            'party_tags.id',
                            'party_tags.name',
                            'party_tags.code',
                        ])
                    )
                    ->multiple()
                    ->searchable()
                    ->preload()
                    ->getOptionLabelFromRecordUsing(
                        fn (PartyTag $record): string => "{$record->name} ({$record->code})"
                    ),
            ])
            ->collapsible();
    }
}
