<?php

declare(strict_types=1);

namespace Init\Publication\Handlers;

use Init\Photon\VersionedState\EventStore;
use Init\Publication\Aggregates\PublicationTermMembership;
use Init\Publication\Commands\ReplacePublicationTermMembership;
use Init\Publication\Events\PublicationTermMembershipReplaced;
use Init\Publication\Models\Publication;
use Init\Publication\Support\PublicationEntityRegistry;
use Init\Publication\Support\PublicationMutationGuard;
use Init\Taxonomy\Models\TaxonomyTerm;

final class ReplacePublicationTermMembershipHandler
{
    public function __construct(
        private readonly EventStore $events,
        private readonly PublicationMutationGuard $guard,
    ) {}

    public function handle(ReplacePublicationTermMembership $command): void
    {
        $actor = $this->guard->authorizeEntity($command->entityCode);

        $publication = Publication::liveQuery()->find($command->publicationId);

        if (! $publication instanceof Publication) {
            throw new \LogicException(sprintf(
                'Publication [%s] does not exist.',
                $command->publicationId,
            ));
        }

        if ($publication->entity_code !== $command->entityCode) {
            throw new \LogicException(sprintf(
                'Publication [%s] belongs to entity [%s], not [%s].',
                $command->publicationId,
                $publication->entity_code,
                $command->entityCode,
            ));
        }

        $categoryTermIds = $this->validateTermIds(
            $this->normalizeTermIds($command->categoryTermIds),
            PublicationEntityRegistry::categoryTaxonomyId($command->entityCode),
            'category',
        );
        $tagTermIds = $this->validateTermIds(
            $this->normalizeTermIds($command->tagTermIds),
            PublicationEntityRegistry::tagTaxonomyId($command->entityCode),
            'tag',
        );

        $event = $this->guard->stampActor(new PublicationTermMembershipReplaced(
            publicationId: $command->publicationId,
            entityCode: $command->entityCode,
            categoryTermIds: $categoryTermIds,
            tagTermIds: $tagTermIds,
        ), $actor);

        $this->events->append(
            $event,
            PublicationTermMembership::TYPE,
            $command->publicationId,
            $command->expectedAggregateVersion,
        );
    }

    /**
     * @param  list<string>  $termIds
     * @return list<string>
     */
    private function validateTermIds(array $termIds, ?string $taxonomyId, string $kind): array
    {
        if ($termIds === []) {
            return [];
        }

        if (! is_string($taxonomyId) || $taxonomyId === '') {
            throw new \LogicException(sprintf(
                'Publication %s taxonomy is not configured.',
                $kind,
            ));
        }

        $count = TaxonomyTerm::query()
            ->where('taxonomy_id', $taxonomyId)
            ->whereIn('id', $termIds)
            ->count();

        if ($count !== count($termIds)) {
            throw new \InvalidArgumentException(sprintf(
                'Publication %s terms must belong to taxonomy [%s].',
                $kind,
                $taxonomyId,
            ));
        }

        return $termIds;
    }

    /**
     * @param  list<string>  $termIds
     * @return list<string>
     */
    private function normalizeTermIds(array $termIds): array
    {
        $normalized = [];

        foreach ($termIds as $termId) {
            $trimmed = trim($termId);

            if ($trimmed === '') {
                continue;
            }

            $normalized[$trimmed] = $trimmed;
        }

        return array_values($normalized);
    }
}
