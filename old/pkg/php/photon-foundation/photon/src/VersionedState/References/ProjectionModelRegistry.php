<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\References;

/**
 * Maps an aggregate_type string to an Eloquent model FQCN used for live
 * resolution. Decouples the references foundation from domain models so
 * the resolver can stay generic.
 */
final class ProjectionModelRegistry
{
    /** @var array<string, class-string> */
    private array $map = [];

    /**
     * @param  class-string  $modelClass
     */
    public function register(string $aggregateType, string $modelClass): void
    {
        $this->map[$aggregateType] = $modelClass;
    }

    /**
     * @return class-string|null
     */
    public function classFor(string $aggregateType): ?string
    {
        return $this->map[$aggregateType] ?? null;
    }
}
