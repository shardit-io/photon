<?php

namespace Init\Parties\Listing\Filament\Resources\Listings\Pages;

use Init\Parties\Filament\Cluster\Resources\Parties\PartyResource;
use Init\Parties\Listing\Filament\Resources\Listings\PartyListingResource;
use Init\Parties\Models\Party;

class ManagePartyListing extends ManageSubjectListing
{
    public function mount(Party $party): void
    {
        $party->load(['organizationProfile', 'personProfile', 'listing.terms']);
        $this->bootListingPage($party, $party);
    }

    public function getTitle(): string
    {
        return 'Объявление участника';
    }

    public function getHeading(): string
    {
        return 'Объявление участника';
    }

    public function getSubheading(): ?string
    {
        return null;
    }

    public function getBreadcrumbs(): array
    {
        return [
            PartyResource::getUrl() => 'Участники',
            PartyResource::getUrl('edit', ['record' => $this->party]) => 'Редактирование',
            PartyListingResource::getUrl('party', ['party' => $this->party]) => 'Объявление',
        ];
    }
}
