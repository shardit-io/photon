<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Actions\Action;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;
use Init\Parties\Models\Party;
use Init\Parties\Models\PartyContact;

class PartyContactsSection
{
    public static function make(): Section
    {
        return Section::make('Контакты')
            ->schema([
                Repeater::make('contacts')
                    ->relationship('contacts')
                    ->hiddenLabel()
                    ->label('Контакты')
                    ->defaultItems(0)
                    ->columns(2)
                    ->schema(PartyContactForm::fields())
                    ->itemLabel(fn(array $state): ?string => PartyContactForm::itemLabel($state))
                    ->extraItemActions([
                        Action::make('manage')
                            ->label('Открыть')
                            ->icon('heroicon-m-arrow-top-right-on-square')
                            ->tooltip('Открыть контакт')
                            ->url(function (array $arguments, Repeater $component): ?string {
                                /** @var Party|null $party */
                                $party = $component->getRecord();
                                /** @var PartyContact|null $contact */
                                $contact = $component->getCachedExistingRecords()->get($arguments['item']);

                                if ((! $party) || (! $contact)) {
                                    return null;
                                }

                                return PartyResource::getUrl('contact', [
                                    'record' => $party,
                                    'contact' => $contact,
                                ]);
                            })
                            ->visible(function (array $arguments, Repeater $component): bool {
                                return ($component->getRecord() instanceof Party)
                                    && ($component->getCachedExistingRecords()->get($arguments['item']) instanceof PartyContact);
                            }),
                    ]),
            ])
            ->collapsible();
    }
}
