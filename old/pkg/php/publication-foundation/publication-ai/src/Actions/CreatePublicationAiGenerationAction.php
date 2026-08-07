<?php

namespace Init\PublicationAi\Actions;

use Init\Publication\Models\Publication;
use Init\PublicationAi\Data\PublicationAiParametersData;
use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Support\PublicationAiConfig;
use Init\PublicationAi\Support\PublicationAiSourceSnapshotFactory;

class CreatePublicationAiGenerationAction
{
    public function __construct(
        protected PublicationAiConfig $config,
        protected PublicationAiSourceSnapshotFactory $snapshots,
    ) {
    }

    /**
     * @param array<string, mixed> $parameters
     */
    public function handle(Publication $publication, array $parameters): PublicationAiGeneration
    {
        $parameters = PublicationAiParametersData::fromArray(array_replace([
            'locale' => $this->config->defaultLocale(),
        ], $parameters));

        return PublicationAiGeneration::query()->create([
            'publication_id' => $publication->getKey(),
            'status' => PublicationAiGenerationStatus::DRAFT,
            'outline_target' => $parameters->outlineTarget,
            'section_target' => $parameters->sectionTarget,
            'parameters' => $parameters->toArray(),
            'source_snapshot' => $this->snapshots->makeGenerationSnapshot($publication, $parameters->locale),
        ]);
    }
}
