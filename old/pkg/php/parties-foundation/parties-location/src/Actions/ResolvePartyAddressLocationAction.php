<?php

namespace Init\Parties\Location\Actions;

use Init\Locations\Actions\ResolvePointLocationAction;
use Init\Locations\Models\Location;
use Init\Parties\Models\PartyAddress;

class ResolvePartyAddressLocationAction
{
    public function __construct(
        private readonly ResolvePointLocationAction $resolvePointLocation,
    ) {}

    public function execute(string $addressId): ?Location
    {
        $address = PartyAddress::query()->findOrFail($addressId);

        if ($address->latitude === null || $address->longitude === null) {
            return null;
        }

        $countryCode = $this->resolveCountryCode($address);

        $resolved = $this->resolvePointLocation->execute(
            latitude: (float) $address->latitude,
            longitude: (float) $address->longitude,
            countryCode: $countryCode,
        );

        foreach (['district', 'city', 'region'] as $type) {
            $location = $resolved[$type] ?? null;

            if ($location instanceof Location) {
                return $location;
            }
        }

        return collect($resolved)
            ->first(fn(mixed $location): bool => $location instanceof Location);
    }

    protected function resolveCountryCode(PartyAddress $address): ?string
    {
        $countryCode = $address->custom_country_code ?: $address->geo_country_code;

        return filled($countryCode)
            ? strtoupper((string) $countryCode)
            : null;
    }
}
