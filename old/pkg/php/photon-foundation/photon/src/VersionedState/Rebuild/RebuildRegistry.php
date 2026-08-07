<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Rebuild;

use LogicException;

final class RebuildRegistry
{
    /** @var array<string, RebuildDefinition> */
    private array $definitions = [];

    public function register(RebuildDefinition $definition): void
    {
        $type = trim($definition->type());

        if ($type === '') {
            throw new LogicException('RebuildDefinition::type() must return a non-empty string.');
        }

        if (isset($this->definitions[$type])) {
            throw new LogicException(sprintf(
                'Rebuild definition [%s] is already registered.',
                $type,
            ));
        }

        $this->definitions[$type] = $definition;
    }

    public function for(string $type): ?RebuildDefinition
    {
        return $this->definitions[$type] ?? null;
    }

    /**
     * @return list<RebuildDefinition>
     */
    public function all(): array
    {
        return array_values($this->definitions);
    }
}
