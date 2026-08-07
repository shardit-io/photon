<?php

namespace Init\Parties\Listing\Support;

use Init\Parties\Listing\Filament\Resources\Listings\PartyListingResource;
use Init\Parties\Listing\Models\PartyListing;
use Init\Parties\Models\Party;
use Init\Parties\Models\PartyAddress;
use Init\Parties\Models\PartyContact;

class PartyListingSubjectPresenter
{
    public static function partyLabel(?Party $party): string
    {
        if (! $party) {
            return 'Без участника';
        }

        $organization = $party->organizationProfile?->full_legal_name ?: $party->organizationProfile?->short_name;
        $person = trim(implode(' ', array_filter([
            $party->personProfile?->last_name,
            $party->personProfile?->first_name,
            $party->personProfile?->middle_name,
        ])));

        return $organization ?: ($person ?: 'Без названия');
    }

    public static function subjectTypeLabel(mixed $subject): string
    {
        return match (true) {
            $subject instanceof Party => 'Участник',
            $subject instanceof PartyContact => 'Контакт',
            $subject instanceof PartyAddress => 'Адрес',
            default => 'Неизвестно',
        };
    }

    public static function subjectLabel(mixed $subject): string
    {
        return match (true) {
            $subject instanceof Party => static::partyLabel($subject),
            $subject instanceof PartyContact => $subject->value ?: ($subject->label ?: 'Контакт'),
            $subject instanceof PartyAddress => $subject->custom_formatted_address ?: ($subject->geo_formatted_address ?: ($subject->label ?: 'Адрес')),
            default => 'Неизвестный subject',
        };
    }

    public static function subjectUrl(PartyListing $listing): ?string
    {
        $listing->loadMissing([
            'subject',
            'party.organizationProfile',
            'party.personProfile',
        ]);

        $subject = $listing->subject;

        return match (true) {
            $subject instanceof Party => PartyListingResource::getUrl('party', ['party' => $subject]),
            $subject instanceof PartyContact => PartyListingResource::getUrl('contact', [
                'party' => $subject->party_id,
                'contact' => $subject,
            ]),
            $subject instanceof PartyAddress => PartyListingResource::getUrl('address', [
                'party' => $subject->party_id,
                'address' => $subject,
            ]),
            default => null,
        };
    }
}
