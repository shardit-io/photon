<?php

namespace Init\Qdrant\Dtos\Collection\Create;

use Spatie\LaravelData\Data;

class VectorParams extends Data
{
    public function __construct(
        public readonly string $name,
        public readonly int $size,
        public readonly Distance $distance,
    ) {}

    public static function new(string $name, int $size, Distance $distance): self
    {
        return self::from([
            'name' => $name,
            'size' => $size,
            'distance' => $distance,
        ]);
    }
}
