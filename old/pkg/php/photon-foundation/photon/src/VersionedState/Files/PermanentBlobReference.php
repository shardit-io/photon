<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

final readonly class PermanentBlobReference implements \JsonSerializable
{
    public function __construct(
        public string $key,
        public string $originalFilename,
        public ?string $contentType = null,
        public ?int $sizeBytes = null,
        public ?string $checksum = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            key: (string) ($data['key'] ?? ''),
            originalFilename: (string) ($data['originalFilename'] ?? $data['original_filename'] ?? basename((string) ($data['key'] ?? 'blob'))),
            contentType: isset($data['contentType']) || isset($data['content_type'])
                ? (string) ($data['contentType'] ?? $data['content_type'])
                : null,
            sizeBytes: isset($data['sizeBytes']) || isset($data['size_bytes'])
                ? (int) ($data['sizeBytes'] ?? $data['size_bytes'])
                : null,
            checksum: isset($data['checksum']) ? (string) $data['checksum'] : null,
        );
    }

    public static function fromStoredKey(string $key): self
    {
        return new self(
            key: $key,
            originalFilename: basename($key),
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toArray(): array
    {
        return [
            'kind' => 'permanent',
            'key' => $this->key,
            'originalFilename' => $this->originalFilename,
            'contentType' => $this->contentType,
            'sizeBytes' => $this->sizeBytes,
            'checksum' => $this->checksum,
        ];
    }

    /**
     * @return array<string, scalar|null>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
