<?php

declare(strict_types=1);

namespace Init\Photon\CodeGeneration\LegacyImporters;

final class LegacyImporterGenerationOptions
{
    public function __construct(
        public readonly bool $withTests = false,
        public readonly ?string $providerClass = null,
    ) {}
}
