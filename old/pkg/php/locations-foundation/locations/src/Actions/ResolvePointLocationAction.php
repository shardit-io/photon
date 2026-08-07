<?php

namespace Init\Locations\Actions;

class ResolvePointLocationAction
{
    public function __construct(
        private readonly ResolveContainingLocationAction $resolveContainingLocation,
        private readonly FindNearestLocationAction $findNearestLocation,
    ) {}

    /**
     * @param list<string> $types
     * @return array<string, \Init\Locations\Models\Location|null>
     */
    public function execute(float $latitude, float $longitude, ?string $countryCode = null, array $types = ['region', 'city', 'district']): array
    {
        $result = [];
        $fallbackTypes = (array) config('locations.resolver.nearest_fallback_types', ['city']);

        foreach ($types as $type) {
            $resolved = $this->resolveContainingLocation->execute(
                latitude: $latitude,
                longitude: $longitude,
                type: $type,
                countryCode: $countryCode,
            );

            if ($resolved === null && in_array($type, $fallbackTypes, true)) {
                $resolved = $this->findNearestLocation->execute(
                    latitude: $latitude,
                    longitude: $longitude,
                    type: $type,
                    countryCode: $countryCode,
                );
            }

            $result[$type] = $resolved;
        }

        return $result;
    }
}
