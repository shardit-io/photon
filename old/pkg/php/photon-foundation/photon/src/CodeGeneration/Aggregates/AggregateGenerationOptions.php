<?php

declare(strict_types=1);

namespace Init\Photon\CodeGeneration\Aggregates;

final readonly class AggregateGenerationOptions
{
    public function __construct(
        public bool $withTests = false,
        public bool $withUpcaster = false,
        public bool $withSaga = false,
    ) {}
}
