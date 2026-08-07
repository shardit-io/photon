<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Migration;

use LogicException;

final class LegacyImportDefinition
{
    private function __construct(
        private readonly string $operationKind,
        private readonly ?LegacyImportSource $source = null,
        private readonly int $batchSize = 250,
        private readonly int $progressEvery = 250,
    ) {
        if (trim($this->operationKind) === '') {
            throw new LogicException('Legacy import operation kind must be a non-empty string.');
        }

        if ($this->batchSize < 1) {
            throw new LogicException('Legacy import batch size must be at least 1.');
        }

        if ($this->progressEvery < 1) {
            throw new LogicException('Legacy import progress cadence must be at least 1.');
        }
    }

    public static function make(string $operationKind): self
    {
        return new self($operationKind);
    }

    public function source(LegacyImportSource $source): self
    {
        return new self(
            operationKind: $this->operationKind,
            source: $source,
            batchSize: $this->batchSize,
            progressEvery: $this->progressEvery,
        );
    }

    public function batchSize(int $batchSize): self
    {
        return new self(
            operationKind: $this->operationKind,
            source: $this->source,
            batchSize: $batchSize,
            progressEvery: $this->progressEvery,
        );
    }

    public function progressEvery(int $progressEvery): self
    {
        return new self(
            operationKind: $this->operationKind,
            source: $this->source,
            batchSize: $this->batchSize,
            progressEvery: $progressEvery,
        );
    }

    public function operationKind(): string
    {
        return $this->operationKind;
    }

    public function sourceOrFail(): LegacyImportSource
    {
        return $this->source
            ?? throw new LogicException('Legacy import definition must declare a source.');
    }

    public function batchSizeValue(): int
    {
        return $this->batchSize;
    }

    public function progressEveryValue(): int
    {
        return $this->progressEvery;
    }
}
