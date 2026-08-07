<?php

declare(strict_types=1);

namespace Init\Photon\CodeGeneration\Aggregates;

final class GeneratedAggregatePlan
{
    /**
     * @param  array<string, string>  $writes
     * @param  list<string>  $collisions
     */
    public function __construct(
        public readonly string $aggregate,
        public readonly string $aggregateType,
        public readonly string $table,
        public readonly array $writes,
        public readonly string $registryPath,
        public readonly string $registryContents,
        public readonly array $collisions,
    ) {}

    public function migrationPath(): string
    {
        return array_key_first(array_filter(
            $this->writes,
            static fn (string $path): bool => str_contains($path, '/database/migrations/'),
            ARRAY_FILTER_USE_KEY,
        )) ?? '';
    }
}
