<?php

namespace Init\Photon\Profiles\Data;

readonly class WebsiteProfileDashboardScope
{
    /**
     * @param  list<string>  $visibleProfileIds
     */
    public function __construct(
        public bool $includesProfileCollection = true,
        public array $visibleProfileIds = [],
    ) {
    }

    public static function collection(): self
    {
        return new self;
    }

    /**
     * @param  list<string>  $profileIds
     */
    public static function profiles(array $profileIds): self
    {
        return new self(
            includesProfileCollection: false,
            visibleProfileIds: array_values(array_unique(array_filter(
                array_map(
                    static fn (mixed $profileId): string => trim((string) $profileId),
                    $profileIds,
                ),
                static fn (string $profileId): bool => $profileId !== '',
            ))),
        );
    }

    public function allowsProfile(string $profileId): bool
    {
        $normalizedProfileId = trim($profileId);

        if ($normalizedProfileId === '') {
            return false;
        }

        return $this->includesProfileCollection
            || in_array($normalizedProfileId, $this->visibleProfileIds, true);
    }
}
