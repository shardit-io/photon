<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Crdt;

final class PrefetchedDocumentBodySnapshot
{
    /**
     * @param  resource|null  $stream
     */
    public function __construct(
        private readonly DocumentBodySnapshotDescriptor $descriptor,
        private readonly ?string $inlineContents = null,
        private readonly mixed $stream = null,
    ) {}

    public function contents(): string
    {
        if (is_string($this->inlineContents)) {
            $this->assertIntegrity($this->inlineContents);

            return $this->inlineContents;
        }

        if (! is_resource($this->stream)) {
            throw DocumentBodySnapshotUnavailable::missing($this->descriptor->snapshotUrl);
        }

        $contents = stream_get_contents($this->stream);

        if (is_resource($this->stream)) {
            fclose($this->stream);
        }

        if (! is_string($contents)) {
            throw DocumentBodySnapshotUnavailable::missing($this->descriptor->snapshotUrl);
        }

        $this->assertIntegrity($contents);

        return $contents;
    }

    private function assertIntegrity(string $contents): void
    {
        if (
            strlen($contents) !== $this->descriptor->sizeBytes
            || hash('sha256', $contents) !== $this->descriptor->checksum
        ) {
            throw DocumentBodySnapshotUnavailable::corrupt($this->descriptor->snapshotUrl);
        }
    }
}
