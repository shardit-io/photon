<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

use RuntimeException;

final class ConcurrencyException extends RuntimeException
{
    public function __construct(
        public readonly string $aggregateType,
        public readonly string $aggregateId,
        public readonly ?int $expectedVersion,
        public readonly int $actualVersion,
    ) {
        parent::__construct(sprintf(
            'Concurrency conflict for %s %s: expected version %s, actual %d.',
            $aggregateType,
            $aggregateId,
            $expectedVersion === null ? 'null' : (string) $expectedVersion,
            $actualVersion,
        ));
    }

    public static function between(string $aggregateType, string $aggregateId, ?int $expected, int $actual): self
    {
        return new self($aggregateType, $aggregateId, $expected, $actual);
    }
}
