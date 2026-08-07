<?php

namespace Init\Photon\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

class PhotonAreaData extends Data
{
    /**
     * @param array<int, PhotonBlockData> $blocks
     */
    public function __construct(
        public string $id,
        public ?string $label,
        #[DataCollectionOf(PhotonBlockData::class)]
        public array $blocks,
    ) {
    }
}
