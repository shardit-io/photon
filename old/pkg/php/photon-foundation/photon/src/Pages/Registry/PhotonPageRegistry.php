<?php

namespace Init\Photon\Pages\Registry;

use Init\Photon\Pages\Contracts\PhotonPageDefinition;

class PhotonPageRegistry
{
    /**
     * @var array<string, PhotonPageDefinition>
     */
    protected array $pages = [];

    public function register(PhotonPageDefinition $page): void
    {
        $this->pages[$page->key()] = $page;
    }

    public function find(string $key): ?PhotonPageDefinition
    {
        return $this->pages[$key] ?? null;
    }

    /**
     * @return array<int, PhotonPageDefinition>
     */
    public function all(): array
    {
        return array_values($this->pages);
    }
}
