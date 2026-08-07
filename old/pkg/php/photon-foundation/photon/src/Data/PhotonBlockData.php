<?php

namespace Init\Photon\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

class PhotonBlockData extends Data
{
    /**
     * @param array<string, mixed> $props
     * @param array<string, array<string, mixed>> $bindings
     * @param array<int, PhotonAreaData> $areas
     */
    public function __construct(
        public string $id,
        public string $module,
        public string $type,
        public array $props,
        public array $bindings = [],
        #[DataCollectionOf(PhotonAreaData::class)]
        public array $areas = [],
    ) {
    }
}
