<?php

namespace Init\PublicationAi\Actions;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Init\PublicationAi\Data\PublicationAiOutlineData;
use Init\PublicationAi\Data\PublicationAiParametersData;
use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Models\PublicationAiGeneration;
use Init\PublicationAi\Support\PublicationAiConfig;
use Init\PublicationAi\Support\PublicationAiPromptFactory;
use Init\PublicationAi\Support\PublicationAiUsageCalculator;
use Throwable;

use function Laravel\Ai\agent;

class GeneratePublicationOutlineAction
{
    public function __construct(
        protected PublicationAiPromptFactory $prompts,
        protected PublicationAiConfig $config,
        protected PublicationAiUsageCalculator $usageCalculator,
        protected FinalizePublicationAiGenerationAction $finalize,
    ) {
    }

    public function handle(PublicationAiGeneration $generation): PublicationAiGeneration
    {
        $generation->loadMissing('publication');

        $publication = $generation->publication;

        if (! $publication) {
            throw new \RuntimeException('Publication is required for outline generation.');
        }

        $parameters = PublicationAiParametersData::fromArray($generation->parameters ?? []);
        $outlineTarget = $generation->outline_target ?: $parameters->outlineTarget;

        try {
            $response = agent(
                instructions: $this->prompts->outlineInstructions(),
                schema: function (JsonSchema $schema): array {
                    return [
                        'title' => $schema->string()->required(),
                        'excerpt' => $schema->string()->nullable(),
                        'seo_keywords' => $schema->array()
                            ->items($schema->string())
                            ->nullable(),
                        'sections' => $schema->array()
                            ->items(
                                $schema->object([
                                    'title' => $schema->string()->required(),
                                    'summary' => $schema->string()->required(),
                                    'goal' => $schema->string()->nullable(),
                                    'target_words' => $schema->integer()->required(),
                                ])->withoutAdditionalProperties()
                            )
                            ->min(3)
                            ->required(),
                    ];
                },
            )->prompt(
                prompt: $this->prompts->makeOutlinePrompt($generation, $parameters),
                provider: $this->config->provider($outlineTarget),
                model: $this->config->model($outlineTarget),
            );
        } catch (Throwable $e) {
            $generation->forceFill([
                'status' => PublicationAiGenerationStatus::FAILED,
                'error' => $e->getMessage(),
                'failed_at' => now(),
            ])->save();

            throw $e;
        }

        $outline = PublicationAiOutlineData::fromArray($response->toArray());
        $outlineUsage = $this->usageCalculator->usageToArray($response->usage);
        $outlineCosts = $this->usageCalculator->estimate($outlineTarget, $response->usage);

        $generation->sections()->delete();

        $generation->forceFill([
            'status' => PublicationAiGenerationStatus::OUTLINE_PENDING_APPROVAL,
            'outline_target' => $outlineTarget,
            'outline' => $outline->toArray(),
            'usage' => array_replace((array) $generation->usage, [
                'outline' => $outlineUsage,
            ]),
            'costs' => array_replace((array) $generation->costs, [
                'outline' => $outlineCosts,
            ]),
            'rich_content' => null,
            'compiled_content' => null,
            'batch_id' => null,
            'error' => null,
            'failed_at' => null,
            'outline_generated_at' => now(),
        ])->save();

        return $this->finalize->handle($generation->fresh('sections'));
    }
}
