<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

final readonly class StagedBlobReference implements \JsonSerializable
{
    public function __construct(
        public string $stagingKey,
        public string $originalFilename,
        public ?string $contentType = null,
        public ?int $sizeBytes = null,
        public ?string $checksum = null,
        public ?string $uploadedBy = null,
        public ?string $context = null,
        public ?int $expiresAt = null,
        public ?string $signature = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            stagingKey: (string) ($data['stagingKey'] ?? $data['staging_key'] ?? ''),
            originalFilename: (string) ($data['originalFilename'] ?? $data['original_filename'] ?? ''),
            contentType: isset($data['contentType']) || isset($data['content_type'])
                ? (string) ($data['contentType'] ?? $data['content_type'])
                : null,
            sizeBytes: isset($data['sizeBytes']) || isset($data['size_bytes'])
                ? (int) ($data['sizeBytes'] ?? $data['size_bytes'])
                : null,
            checksum: isset($data['checksum']) ? (string) $data['checksum'] : null,
            uploadedBy: isset($data['uploadedBy']) || isset($data['uploaded_by'])
                ? (string) ($data['uploadedBy'] ?? $data['uploaded_by'])
                : null,
            context: isset($data['context']) ? (string) $data['context'] : null,
            expiresAt: isset($data['expiresAt']) ? (int) $data['expiresAt'] : null,
            signature: isset($data['signature']) || isset($data['sig'])
                ? (string) ($data['signature'] ?? $data['sig'])
                : null,
        );
    }

    /**
     * @return array<string, scalar|null>
     */
    public function toArray(): array
    {
        return [
            'kind' => 'staged',
            'stagingKey' => $this->stagingKey,
            'originalFilename' => $this->originalFilename,
            'contentType' => $this->contentType,
            'sizeBytes' => $this->sizeBytes,
            'checksum' => $this->checksum,
            'uploadedBy' => $this->uploadedBy,
            'context' => $this->context,
            'expiresAt' => $this->expiresAt,
            'signature' => $this->signature,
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
