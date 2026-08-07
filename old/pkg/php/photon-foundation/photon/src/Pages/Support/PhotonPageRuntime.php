<?php

namespace Init\Photon\Pages\Support;

use Init\Photon\Pages\Contracts\PhotonPageDefinition;

class PhotonPageRuntime
{
    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly string $key,
        public readonly string $name,
        public readonly ?string $description,
        public readonly ?string $group,
        public readonly string $kind,
        public readonly string $route,
        public readonly string $routePattern,
        public readonly ?string $navigationRoute,
        public readonly bool $canOpen,
        public readonly bool $canDuplicate,
        public readonly bool $isDynamic,
        public readonly ?PhotonPageDefinition $definition = null,
        public readonly array $context = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toCatalogItem(): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'group' => $this->group,
            'kind' => $this->kind,
            'route' => $this->route,
            'routePattern' => $this->routePattern,
            'navigationRoute' => $this->navigationRoute,
            'canOpen' => $this->canOpen,
            'canDuplicate' => $this->canDuplicate,
            'isDynamic' => $this->isDynamic,
        ];
    }
}
