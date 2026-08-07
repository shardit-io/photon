<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Events;

use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\Migration\LegacyDataImportedEvent;

final class ProfileBranchImported extends LegacyDataImportedEvent
{
    public const STATE_DRAFT = 'draft';

    public const STATE_PUBLISHED = 'published';

    public const STATE_ARCHIVED = 'archived';

    /**
     * @param  array<string, mixed>  $profile
     * @param  array<string, mixed>  $createdBy
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $tree
     */
    public function __construct(
        public readonly string $profileId,
        public readonly string $legacyBranchId,
        public readonly string $releaseId,
        public readonly array $profile,
        public readonly string $branchName,
        public readonly string $branchState,
        public readonly string $headRevisionId,
        public readonly ?string $createdFromRevisionId,
        public readonly bool $isMain,
        public readonly bool $isLocked,
        public readonly string $directWritePolicy,
        public readonly array $createdBy,
        public readonly array $meta,
        public readonly string $treeHash,
        public readonly array $tree,
        ?string $eventId = null,
        ?EventMetadata $metadata = null,
    ) {
        self::assertBranchState($branchState);

        parent::__construct($eventId, $metadata);
    }

    public static function schemaVersion(): int
    {
        return 1;
    }

    public static function assertBranchState(string $branchState): void
    {
        if (! in_array($branchState, self::states(), true)) {
            throw new \InvalidArgumentException(sprintf(
                'Unsupported imported profile branch state [%s].',
                $branchState,
            ));
        }
    }

    /**
     * @return list<string>
     */
    public static function states(): array
    {
        return [
            self::STATE_DRAFT,
            self::STATE_PUBLISHED,
            self::STATE_ARCHIVED,
        ];
    }
}
