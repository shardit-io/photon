<?php

declare(strict_types=1);

namespace Init\Photon\Pages\Crdt;

final readonly class DocumentBodySnapshotInput
{
    private function __construct(
        public string $locale,
        public ?string $temporaryUploadId,
        public ?string $expectedSourceDocumentId,
        public ?string $serverSnapshotContents = null,
    ) {}

    public static function fromTemporaryUpload(
        string $locale,
        string $temporaryUploadId,
        ?string $expectedSourceDocumentId = null,
    ): self {
        return new self(
            locale: self::normalizeLocale($locale),
            temporaryUploadId: trim($temporaryUploadId),
            expectedSourceDocumentId: self::normalizeOptionalIdentifier($expectedSourceDocumentId),
        );
    }

    /**
     * Server-synthesized body snapshot — the contents are an already-encoded
     * photon-yjs snapshot (produced in-process by {@see YDocSnapshotter::encodeBlocks})
     * rather than an untrusted client upload. Used by the profile→ES reconcile,
     * where the body blocks already exist server-side and never travel through a
     * temporary upload. {@see YDocBlobStore::finalize} persists these directly.
     */
    public static function fromServerSnapshot(
        string $locale,
        string $snapshotContents,
    ): self {
        return new self(
            locale: self::normalizeLocale($locale),
            temporaryUploadId: null,
            expectedSourceDocumentId: null,
            serverSnapshotContents: $snapshotContents,
        );
    }

    public function hasTemporaryUpload(): bool
    {
        return is_string($this->temporaryUploadId) && trim($this->temporaryUploadId) !== '';
    }

    public function hasServerSnapshot(): bool
    {
        return is_string($this->serverSnapshotContents) && trim($this->serverSnapshotContents) !== '';
    }

    private static function normalizeLocale(string $locale): string
    {
        $normalized = trim(strtolower($locale));

        return $normalized === '' ? 'en' : $normalized;
    }

    private static function normalizeOptionalIdentifier(?string $identifier): ?string
    {
        if (! is_string($identifier)) {
            return null;
        }

        $normalized = trim($identifier);

        return $normalized === '' ? null : $normalized;
    }
}
