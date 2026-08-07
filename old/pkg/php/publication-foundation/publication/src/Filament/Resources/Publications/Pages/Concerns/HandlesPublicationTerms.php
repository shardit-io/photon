<?php

namespace Init\Publication\Filament\Resources\Publications\Pages\Concerns;

use Init\Photon\VersionedState\CommandBus;
use Init\Publication\Commands\ReplacePublicationTermMembership;
use Init\Publication\Filament\Cluster\Resources\Publications\Schemas\PublicationForm;
use Init\Publication\Models\Publication;

trait HandlesPublicationTerms
{
    /** @var list<string> */
    protected array $pendingCategoryTermIds = [];

    /** @var list<string> */
    protected array $pendingTagTermIds = [];

    protected ?int $pendingMembershipAggregateVersion = 0;

    protected function mutatePublicationFormDataBeforeFill(array $data): array
    {
        $summary = $this->record->summary()
            ->with(['categories.term', 'tags.term'])
            ->first();

        $this->pendingMembershipAggregateVersion = $summary?->membership_aggregate_version ?? 0;

        $data['category_term_ids'] = $summary?->categories
            ->pluck('taxonomy_term_id')
            ->all() ?? [];

        $data['tag_term_ids'] = $summary?->tags
            ->pluck('taxonomy_term_id')
            ->all() ?? [];

        return [
            ...$data,
            ...PublicationForm::translationState($this->record),
        ];
    }

    protected function extractPublicationTermIds(array $data): array
    {
        $this->pendingCategoryTermIds = array_values(array_unique(array_filter($data['category_term_ids'] ?? [])));
        $this->pendingTagTermIds = array_values(array_unique(array_filter($data['tag_term_ids'] ?? [])));

        unset($data['category_term_ids'], $data['tag_term_ids']);

        return $data;
    }

    protected function dispatchPublicationTermMembership(Publication $publication): void
    {
        app(CommandBus::class)->dispatch(new ReplacePublicationTermMembership(
            publicationId: (string) $publication->getKey(),
            entityCode: $publication->entity_code,
            categoryTermIds: $this->pendingCategoryTermIds,
            tagTermIds: $this->pendingTagTermIds,
            expectedAggregateVersion: $this->pendingMembershipAggregateVersion,
        ));
    }
}
