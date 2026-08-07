<?php

declare(strict_types=1);

namespace Init\Photon\CodeGeneration\LegacyImporters;

final class LegacyImporterPackageTarget
{
    public function __construct(
        public readonly string $packageName,
        public readonly string $packageRoot,
        public readonly string $sourceNamespace,
        public readonly string $sourcePath,
        public readonly string $testNamespace,
        public readonly string $testPath,
        public readonly string $providerClass,
        public readonly string $providerPath,
    ) {}
}
