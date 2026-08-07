<?php

namespace Init\Photon\Profiles\Data;

readonly class WebsiteProfileSource
{
    public function __construct(
        public string $type = 'blank',
        public ?string $sourceId = null,
        public ?string $sourceRevisionId = null,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            type: is_string($payload['type'] ?? null) ? (string) $payload['type'] : 'blank',
            sourceId: is_string($payload['sourceId'] ?? null)
                ? (string) $payload['sourceId']
                : (is_string($payload['source_id'] ?? null) ? (string) $payload['source_id'] : null),
            sourceRevisionId: is_string($payload['sourceRevisionId'] ?? null)
                ? (string) $payload['sourceRevisionId']
                : (is_string($payload['source_revision_id'] ?? null) ? (string) $payload['source_revision_id'] : null),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'sourceId' => $this->sourceId,
            'sourceRevisionId' => $this->sourceRevisionId,
        ];
    }
}

