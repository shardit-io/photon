<?php

namespace Init\Parties\Listing\Filament\Resources\Listings\Pages;

use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;
use Init\Parties\Models\Party;
use Init\Parties\Models\PartyContact;

class ManagePartyContactListing extends ManageSubjectListing
{
    public function mount(Party $party, PartyContact $contact): void
    {
        abort_unless($contact->party_id === $party->getKey(), 404);

        $this->bootListingPage($party, $contact);
    }

    public function getTitle(): string
    {
        return 'Объявление контакта';
    }

    public function getHeading(): string
    {
        return 'Объявление контакта';
    }

    public function getBreadcrumbs(): array
    {
        return [
            PartyResource::getUrl() => 'Участники',
            PartyResource::getUrl('edit', ['record' => $this->party]) => 'Редактирование',
            PartyResource::getUrl('contact', ['record' => $this->party, 'contact' => $this->getSubject()]) => 'Контакт',
            static::getResource()::getUrl('contact', ['party' => $this->party, 'contact' => $this->getSubject()]) => 'Объявление',
        ];
    }
}
