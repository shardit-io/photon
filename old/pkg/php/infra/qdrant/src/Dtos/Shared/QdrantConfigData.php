<?php

namespace Init\Qdrant\Dtos\Shared;

use Illuminate\Support\Facades\Config;
use Spatie\LaravelData\Data;

class QdrantConfigData extends Data
{
    public function __construct(
        public readonly string $url,
        public readonly ?string $prefix = null,
    ) {}

    public static function fromConfig(): self
    {
        return self::from([
            'url' => (string) Config::get('services.qdrant.url', ''),
            'prefix' => Config::get('services.qdrant.prefix'),
        ]);
    }
}
