<?php

namespace Init\Photon\Pages\Registry;

use Init\Photon\Pages\Contracts\PhotonPageRuntimeDataProvider;
use Init\Photon\Pages\Support\PhotonPageRuntime;

class PhotonPageRuntimeDataRegistry
{
    /**
     * @var array<int, PhotonPageRuntimeDataProvider>
     */
    protected array $providers = [];

    public function register(PhotonPageRuntimeDataProvider $provider): void
    {
        $this->providers[] = $provider;
    }

    /**
     * @return array<int, PhotonPageRuntimeDataProvider>
     */
    public function all(): array
    {
        return $this->providers;
    }

    /**
     * @return array<string, mixed>
     */
    public function resolve(PhotonPageRuntime $page): array
    {
        $values = [];

        foreach ($this->all() as $provider) {
            $resolved = $provider->resolve($page);

            if ($resolved === []) {
                continue;
            }

            $values = [
                ...$values,
                ...$resolved,
            ];
        }

        return $values;
    }
}
