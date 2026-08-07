<?php

namespace Init\Photon\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;

class PhotonDocumentData extends Data
{
    /**
     * @param array<string, mixed> $payload
     */
    public static function createFromPayload(array $payload): self
    {
        $normalized = $payload;
        $updatedAt = $normalized['updatedAt'] ?? null;

        if (! is_string($updatedAt) || blank($updatedAt)) {
            $normalized['updatedAt'] = now()->toISOString();
        }

        return self::from($normalized);
    }

    /**
     * @param array<int, PhotonBlockData> $blocks
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $route,
        public string $updatedAt,
        #[DataCollectionOf(PhotonBlockData::class)]
        public array $blocks,
    ) {
    }
}
