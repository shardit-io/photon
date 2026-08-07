<?php

namespace Init\PublicationAi\Actions;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Init\PublicationAi\Data\PublicationAiOutlineData;
use Init\PublicationAi\Data\PublicationAiOutlineSectionData;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Support\PublicationAiConfig;
use Init\PublicationAi\Support\PublicationAiPromptFactory;
use Init\PublicationAi\Support\PublicationAiUsageCalculator;

use function Laravel\Ai\agent;

class RegeneratePublicationAiOutlineSectionAction
{
    public function __construct(
        protected PublicationAiPromptFactory $prompts,
        protected PublicationAiConfig $config,
        protected PublicationAiUsageCalculator $usageCalculator,
        protected UpdatePublicationAiOutlineAction $updateOutline,
    ) {
    }

    public function handle(PublicationAiGeneration $generation, int $index, string $mode = 'regenerate', ?string $comment = null): PublicationAiGeneration
    {
        $generation->loadMissing('publication', 'sections');

        $outline = PublicationAiOutlineData::fromArray($generation->outline);
        $currentSection = $outline->sections[$index] ?? null;

        if (! $currentSection) {
            throw new \RuntimeException('Outline section not found.');
        }

        $outlineTarget = (string) ($generation->outline_target ?: data_get($generation->parameters, 'outline_target'));

        $response = agent(
            instructions: $this->prompts->outlineInstructions(),
            schema: function (JsonSchema $schema): array {
                return [
                    'title' => $schema->string()->required(),
                    'summary' => $schema->string()->required(),
                    'goal' => $schema->string()->nullable(),
                    'target_words' => $schema->integer()->required(),
                ];
            },
        )->prompt(
            prompt: $this->prompts->makeOutlineSectionPrompt($generation, $currentSection, $index, $mode, $comment),
            provider: $this->config->provider($outlineTarget),
            model: $this->config->model($outlineTarget),
        );

        $regeneratedSection = PublicationAiOutlineSectionData::fromArray($response->toArray());
        $outlineArray = $outline->toArray();
        $outlineArray['sections'][$index] = $regeneratedSection->toArray();

        $existingOutlineUsage = (array) data_get($generation->usage, 'outline', []);
        $existingOutlineCosts = (array) data_get($generation->costs, 'outline', []);
        $sectionsUsage = (array) data_get($generation->usage, 'sections', []);
        $sectionsCosts = (array) data_get($generation->costs, 'sections', []);
        $newOutlineUsage = $this->usageCalculator->usageToArray($response->usage);
        $newOutlineCosts = $this->usageCalculator->estimate($outlineTarget, $response->usage);
        $mergedOutlineUsage = $this->usageCalculator->mergeUsage([$existingOutlineUsage, $newOutlineUsage]);
        $mergedOutlineCosts = $this->usageCalculator->mergeCosts([$existingOutlineCosts, $newOutlineCosts]);

        $generation->forceFill([
            'usage' => array_replace((array) $generation->usage, [
                'outline' => $mergedOutlineUsage,
                'total' => $this->usageCalculator->mergeUsage([$mergedOutlineUsage, $sectionsUsage]),
            ]),
            'costs' => array_replace((array) $generation->costs, [
                'outline' => $mergedOutlineCosts,
                'total' => $this->usageCalculator->mergeCosts([$mergedOutlineCosts, $sectionsCosts]),
            ]),
        ])->save();

        return $this->updateOutline->handle($generation->fresh('sections'), $outlineArray);
    }
}
