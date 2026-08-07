<?php

namespace Init\Parties\Location\Support;

use Init\Locations\Models\Location;

class PartyAddressLocationPresenter
{
    public static function locationOptionLabel(Location $location): string
    {
        return implode(' · ', array_filter([
            $location->name,
            self::typeLabel($location->type),
            $location->country?->code,
        ]));
    }

    public static function locationMetaLabel(?Location $location): ?string
    {
        if (! $location) {
            return null;
        }

        $parts = array_filter([
            self::typeLabel($location->type),
            $location->country?->code,
        ]);

        return filled($parts) ? implode(' · ', $parts) : null;
    }

    public static function typeLabel(?string $type): ?string
    {
        return match ($type) {
            'region' => 'Регион',
            'city' => 'Город',
            'district' => 'Район',
            'town' => 'Город',
            'village' => 'Село',
            default => filled($type) ? $type : null,
        };
    }
}
