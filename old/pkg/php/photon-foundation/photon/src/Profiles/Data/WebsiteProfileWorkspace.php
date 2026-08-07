<?php

namespace Init\Photon\Profiles\Data;

readonly class WebsiteProfileWorkspace
{
    public function __construct(
        public string $profileId,
        public string $branch = 'main',
        public ?string $revisionId = null,
        public bool $readonly = false,
    ) {
    }

    /**
     * @param array<string, mixed> $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            profileId: (string) ($payload['profileId'] ?? $payload['profile_id'] ?? ''),
            branch: is_string($payload['branch'] ?? null) && trim((string) $payload['branch']) !== ''
                ? trim((string) $payload['branch'])
                : 'main',
            revisionId: is_string($payload['revisionId'] ?? null) && trim((string) $payload['revisionId']) !== ''
                ? trim((string) $payload['revisionId'])
                : null,
            readonly: (bool) ($payload['readonly'] ?? false),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'profileId' => $this->profileId,
            'branch' => $this->branch,
            'revisionId' => $this->revisionId,
            'readonly' => $this->readonly || $this->revisionId !== null,
        ];
    }
}

