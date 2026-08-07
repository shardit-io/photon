<?php

namespace Init\Photon\Registry;

use Init\Photon\Contracts\PhotonIntegration;

class PhotonIntegrationRegistry
{
    /**
     * @var array<string, PhotonIntegration>
     */
    protected array $integrations = [];

    public function register(PhotonIntegration $integration): void
    {
        $this->integrations[$integration->module()] = $integration;
    }

    /**
     * @return array<int, PhotonIntegration>
     */
    public function all(): array
    {
        return array_values($this->integrations);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function toArray(): array
    {
        return array_map(
            fn (PhotonIntegration $integration): array => [
                'module' => $integration->module(),
                'label' => $integration->label(),
                'blocks' => $integration->blocks(),
            ],
            $this->all(),
        );
    }
}
