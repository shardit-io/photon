<?php

namespace Init\Parties\Filament\Cluster\Resources\Parties\Schemas;

use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Schemas\Components\Section;
use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;
use Init\Parties\Models\Party;
use Init\Parties\Models\PartyAddress;

class PartyAddressesSection
{
    public static function make(): Section
    {
        return Section::make('Адреса')
            ->schema([
                Repeater::make('addresses')
                    ->relationship('addresses')
                    ->label('Адреса')
                    ->defaultItems(0)
                    ->columns(3)
                    ->schema(PartyAddressForm::fields())
                    ->itemLabel(fn(array $state): ?string => PartyAddressForm::itemLabel($state))
                    ->extraItemActions([
                        Action::make('manage')
                            ->label('Открыть')
                            ->icon('heroicon-m-arrow-top-right-on-square')
                            ->tooltip('Открыть адрес')
                            ->url(function (array $arguments, Repeater $component): ?string {
                                /** @var Party|null $party */
                                $party = $component->getRecord();
                                /** @var PartyAddress|null $address */
                                $address = $component->getCachedExistingRecords()->get($arguments['item']);

                                if ((! $party) || (! $address)) {
                                    return null;
                                }

                                return PartyResource::getUrl('address', [
                                    'record' => $party,
                                    'address' => $address,
                                ]);
                            })
                            ->visible(function (array $arguments, Repeater $component): bool {
                                return ($component->getRecord() instanceof Party)
                                    && ($component->getCachedExistingRecords()->get($arguments['item']) instanceof PartyAddress);
                            }),
                    ]),
            ])
            ->collapsible();
    }
}
