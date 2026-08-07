<?php

namespace Init\Photon\Registry;

use Init\Photon\Contracts\PhotonDocumentDefinition;
use Init\Photon\Data\PhotonDocumentData;

class PhotonDocumentRegistry
{
    /**
     * @var array<string, PhotonDocumentData|PhotonDocumentDefinition>
     */
    protected array $documents = [];

    /**
     * @param array<string, mixed>|PhotonDocumentData $document
     */
    public function register(string $key, array|PhotonDocumentData|PhotonDocumentDefinition $document): void
    {
        if ($document instanceof PhotonDocumentDefinition) {
            $this->documents[$key] = $document;

            return;
        }

        $this->documents[$key] = $document instanceof PhotonDocumentData
            ? $document
            : PhotonDocumentData::createFromPayload($document);
    }

    public function find(string $key): ?PhotonDocumentData
    {
        $document = $this->documents[$key] ?? null;

        return $this->normalize($document);
    }

    /**
     * @return array<string, PhotonDocumentData>
     */
    public function all(): array
    {
        return collect($this->documents)
            ->map(fn (PhotonDocumentData|PhotonDocumentDefinition $document) => $this->normalize($document))
            ->filter()
            ->all();
    }

    protected function normalize(PhotonDocumentData|PhotonDocumentDefinition|null $document): ?PhotonDocumentData
    {
        if ($document === null) {
            return null;
        }

        if ($document instanceof PhotonDocumentData) {
            return $document;
        }

        $resolved = $document->resolve();

        return $resolved instanceof PhotonDocumentData
            ? $resolved
            : PhotonDocumentData::createFromPayload($resolved);
    }
}
