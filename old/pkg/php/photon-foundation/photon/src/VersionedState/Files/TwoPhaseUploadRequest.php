<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Files;

final readonly class TwoPhaseUploadRequest
{
    public function __construct(
        public string $operation,
        public string $aggregateType,
        public string $aggregateId,
        public ?int $aggregateVersion,
        public string $field,
        public StagedBlobReference $stagedBlob,
        public ?string $targetKey = null,
        public ?string $targetEventId = null,
    ) {}

    public static function finalize(
        string $aggregateType,
        string $aggregateId,
        int $aggregateVersion,
        string $field,
        StagedBlobReference $stagedBlob,
        ?string $targetKey = null,
        ?string $targetEventId = null,
    ): self {
        return new self(
            'finalize',
            $aggregateType,
            $aggregateId,
            $aggregateVersion,
            $field,
            $stagedBlob,
            $targetKey,
            $targetEventId,
        );
    }

    public static function cleanup(
        string $aggregateType,
        string $aggregateId,
        string $field,
        StagedBlobReference $stagedBlob,
    ): self {
        return new self('cleanup', $aggregateType, $aggregateId, null, $field, $stagedBlob);
    }

    public function shouldFinalize(): bool
    {
        return $this->operation === 'finalize';
    }
}
