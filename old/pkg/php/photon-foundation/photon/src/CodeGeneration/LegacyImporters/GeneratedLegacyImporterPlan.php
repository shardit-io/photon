<?php

declare(strict_types=1);

namespace Init\Photon\CodeGeneration\LegacyImporters;

final class GeneratedLegacyImporterPlan
{
    /**
     * @param  array<string, string>  $creates
     * @param  array<string, string>  $updates
     * @param  list<string>  $collisions
     */
    public function __construct(
        public readonly string $importer,
        public readonly array $creates,
        public readonly array $updates,
        public readonly array $collisions,
    ) {}

    /**
     * @return list<string>
     */
    public function changedFiles(): array
    {
        return [
            ...array_keys($this->creates),
            ...array_keys($this->updates),
        ];
    }
}
