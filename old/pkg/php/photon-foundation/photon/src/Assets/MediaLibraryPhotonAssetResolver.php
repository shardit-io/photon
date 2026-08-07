<?php

namespace Init\Photon\Assets;

use Init\Spatie\MediaLibrary\TemporaryUploads\Contracts\TemporaryUploadConsumer;
use Init\Photon\Contracts\PhotonAssetResolver;
use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Models\PhotonDocument;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaLibraryPhotonAssetResolver implements PhotonAssetResolver
{
    public function __construct(
        protected TemporaryUploadConsumer $temporaryUploadConsumer,
    ) {
    }

    public function resolve(
        PhotonDocumentData $document,
        PhotonDocument $record,
    ): PhotonDocumentData {
        $payload = $this->normalizeValue($document->toArray(), $record);

        if (! is_array($payload)) {
            return $document;
        }

        $this->pruneUnusedMedia($record, $payload);

        return PhotonDocumentData::createFromPayload($payload);
    }

    /**
     * @param mixed $value
     * @return mixed
     */
    private function normalizeValue(mixed $value, PhotonDocument $record): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if ($this->looksLikeMediaPayload($value)) {
            return $this->normalizeMediaPayload($value, $record);
        }

        $normalized = [];

        foreach ($value as $key => $item) {
            $normalized[$key] = $this->normalizeValue($item, $record);
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function normalizeMediaPayload(array $payload, PhotonDocument $record): array
    {
        $temporaryUploadId = $payload['temporaryUploadId'] ?? null;
        $mediaId = $payload['mediaId'] ?? null;
        $collection = (string) config('photon.asset_collection', 'photon-assets');

        if (is_string($temporaryUploadId) && filled($temporaryUploadId)) {
            $media = $this->temporaryUploadConsumer->consume(
                $temporaryUploadId,
                $record,
                $collection,
            );

            return $this->mergePayloadWithMedia($payload, $media);
        }

        if (is_scalar($mediaId) && filled((string) $mediaId)) {
            $media = $record->getMedia($collection)
                ->first(static fn (Media $candidate): bool => (string) $candidate->getKey() === (string) $mediaId);

            if ($media instanceof Media) {
                return $this->mergePayloadWithMedia($payload, $media);
            }
        }

        return $payload;
    }

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function mergePayloadWithMedia(array $payload, Media $media): array
    {
        return array_merge(
            $payload,
            [
                'kind' => 'media',
                'temporaryUploadId' => null,
                'mediaId' => (string) $media->getKey(),
                'url' => $media->getUrl(),
                'previewUrl' => $media->hasGeneratedConversion('thumb')
                    ? $media->getUrl('thumb')
                    : $media->getUrl(),
                'name' => $media->name,
                'fileName' => $media->file_name,
                'mimeType' => $media->mime_type,
                'size' => (int) $media->size,
                'extension' => $media->extension,
                'width' => $media->getCustomProperty('width'),
                'height' => $media->getCustomProperty('height'),
            ],
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function looksLikeMediaPayload(array $payload): bool
    {
        return ($payload['kind'] ?? null) === 'media'
            || array_key_exists('temporaryUploadId', $payload)
            || (array_key_exists('mediaId', $payload) && array_key_exists('url', $payload));
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function pruneUnusedMedia(PhotonDocument $record, array $payload): void
    {
        $referencedMediaIds = $this->collectReferencedMediaIds($payload);
        $collection = (string) config('photon.asset_collection', 'photon-assets');

        $record->getMedia($collection)
            ->reject(fn (Media $media): bool => in_array((string) $media->getKey(), $referencedMediaIds, true))
            ->each(fn (Media $media) => $media->delete());
    }

    /**
     * @param mixed $value
     * @return array<int, string>
     */
    private function collectReferencedMediaIds(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $ids = [];

        if ($this->looksLikeMediaPayload($value) && is_scalar($value['mediaId'] ?? null) && filled((string) $value['mediaId'])) {
            $ids[] = (string) $value['mediaId'];
        }

        foreach ($value as $item) {
            $ids = [...$ids, ...$this->collectReferencedMediaIds($item)];
        }

        return array_values(array_unique($ids));
    }
}
