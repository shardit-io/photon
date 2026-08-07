<?php

namespace Init\Photon\Site\Registry;

use Init\Photon\Site\Contracts\PhotonSiteFrameRegionDefinition;

class PhotonSiteFrameRegionRegistry
{
    /**
     * @var array<int, PhotonSiteFrameRegionDefinition>
     */
    protected array $regions = [];

    public function register(PhotonSiteFrameRegionDefinition $region): void
    {
        $this->regions[] = $region;
    }

    /**
     * @return array<int, PhotonSiteFrameRegionDefinition>
     */
    public function all(): array
    {
        $regions = $this->regions;

        usort(
            $regions,
            static fn (
                PhotonSiteFrameRegionDefinition $left,
                PhotonSiteFrameRegionDefinition $right,
            ): int => $left->order() <=> $right->order(),
        );

        return $regions;
    }

    public function find(string $key): ?PhotonSiteFrameRegionDefinition
    {
        foreach ($this->regions as $region) {
            if ($region->key() === $key) {
                return $region;
            }
        }

        return null;
    }
}
