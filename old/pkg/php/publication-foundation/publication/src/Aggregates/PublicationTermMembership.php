<?php

declare(strict_types=1);

namespace Init\Publication\Aggregates;

use Init\Photon\VersionedState\Aggregate;
use Init\Publication\Events\PublicationTermMembershipReplaced;

final class PublicationTermMembership extends Aggregate
{
    public const TYPE = 'publication_term_membership';

    private string $publicationId = '';

    private string $entityCode = '';

    /**
     * @var list<string>
     */
    private array $categoryTermIds = [];

    /**
     * @var list<string>
     */
    private array $tagTermIds = [];

    public function publicationId(): string
    {
        return $this->publicationId;
    }

    public function entityCode(): string
    {
        return $this->entityCode;
    }

    /**
     * @return list<string>
     */
    public function categoryTermIds(): array
    {
        return $this->categoryTermIds;
    }

    /**
     * @return list<string>
     */
    public function tagTermIds(): array
    {
        return $this->tagTermIds;
    }

    protected function applyPublicationTermMembershipReplaced(PublicationTermMembershipReplaced $event): void
    {
        $this->publicationId = $event->publicationId;
        $this->entityCode = $event->entityCode;
        $this->categoryTermIds = $event->categoryTermIds;
        $this->tagTermIds = $event->tagTermIds;
    }
}
