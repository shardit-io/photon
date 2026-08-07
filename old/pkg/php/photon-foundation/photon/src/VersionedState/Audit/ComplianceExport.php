<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Audit;

final readonly class ComplianceExport
{
    public function __construct(
        private string $filename,
        private string $mimeType,
        private string $contents,
    ) {}

    public function filename(): string
    {
        return $this->filename;
    }

    public function mimeType(): string
    {
        return $this->mimeType;
    }

    public function contents(): string
    {
        return $this->contents;
    }
}
