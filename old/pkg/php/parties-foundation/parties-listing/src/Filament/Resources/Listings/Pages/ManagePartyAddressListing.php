<?php

namespace Init\Parties\Listing\Filament\Resources\Listings\Pages;

use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;
use Init\Parties\Models\Party;
use Init\Parties\Models\PartyAddress;

class ManagePartyAddressListing extends ManageSubjectListing
{
    public function mount(Party $party, PartyAddress $address): void
    {
        abort_unless($address->party_id === $party->getKey(), 404);

        $this->bootListingPage($party, $address);
    }

    public function getTitle(): string
    {
        return 'Объявление адреса';
    }

    public function getHeading(): string
    {
        return 'Объявление адреса';
    }

    public function getBreadcrumbs(): array
    {
        return [
            PartyResource::getUrl() => 'Участники',
            PartyResource::getUrl('edit', ['record' => $this->party]) => 'Редактирование',
            PartyResource::getUrl('address', ['record' => $this->party, 'address' => $this->getSubject()]) => 'Адрес',
            static::getResource()::getUrl('address', ['party' => $this->party, 'address' => $this->getSubject()]) => 'Объявление',
        ];
    }
}
