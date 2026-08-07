<?php

namespace Init\Photon\Workspace;

class PhotonWorkspace
{
    public function __construct(
        public readonly ?string $profileId = null,
        public readonly string $branch = 'main',
        public readonly ?string $revisionId = null,
        public readonly bool $readonly = false,
    ) {
    }

    /**
     * @param array<string, mixed>|null $payload
     */
    public static function fromPayload(?array $payload): self
    {
        $profileId = is_string($payload['profileId'] ?? null)
            ? trim((string) $payload['profileId'])
            : null;
        $branch = is_string($payload['branch'] ?? null) && trim((string) $payload['branch']) !== ''
            ? trim((string) $payload['branch'])
            : 'main';
        $revisionId = is_string($payload['revisionId'] ?? null) && trim((string) $payload['revisionId']) !== ''
            ? trim((string) $payload['revisionId'])
            : null;
        $readonly = (bool) ($payload['readonly'] ?? false);

        return new self(
            profileId: $profileId !== '' ? $profileId : null,
            branch: $branch,
            revisionId: $revisionId,
            readonly: $readonly || $revisionId !== null,
        );
    }

    public function isDefault(): bool
    {
        return $this->profileId === null
            && $this->branch === 'main'
            && $this->revisionId === null
            && $this->readonly === false;
    }

    public function scopeKey(): string
    {
        return implode(':', [
            $this->profileId ?? 'default',
            $this->branch,
            $this->revisionId ?? 'head',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function capabilities(): array
    {
        $canEdit = ! $this->readonly;

        return [
            'canEdit' => $canEdit,
            'canCommit' => $canEdit,
            'canBranch' => true,
            'canMerge' => ! $this->readonly,
            'canEditMain' => $canEdit && $this->branch === 'main',
            'isReadonlyRevision' => $this->readonly,
            'isMainLocked' => false,
        ];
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
            'readonly' => $this->readonly,
            'scopeKey' => $this->scopeKey(),
            'isDefault' => $this->isDefault(),
        ];
    }
}
