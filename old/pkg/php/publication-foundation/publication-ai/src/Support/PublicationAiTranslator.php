<?php

namespace Init\PublicationAi\Support;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Init\PublicationAi\Data\PublicationAiTranslatedPublicationData;

use function Laravel\Ai\agent;

class PublicationAiTranslator
{
    public function __construct(
        protected PublicationAiPromptFactory $prompts,
    ) {
    }

    /**
     * @param array<string, mixed> $source
     */
    public function translate(array $source, string $sourceLocale, string $targetLocale, string $provider, string $model): PublicationAiTranslatedPublicationData
    {
        $response = agent(
            instructions: $this->prompts->translationInstructions(),
            schema: function (JsonSchema $schema): array {
                return [
                    'title' => $schema->string()->required(),
                    'excerpt' => $schema->string()->nullable(),
                    'sections' => $schema->array()
                        ->items(
                            $schema->object([
                                'title' => $schema->string()->required(),
                                'body' => $schema->string()->required(),
                            ])->withoutAdditionalProperties()
                        )
                        ->min(1)
                        ->required(),
                ];
            },
        )->prompt(
            prompt: $this->prompts->makePublicationTranslationPrompt($source, $sourceLocale, $targetLocale),
            provider: $provider,
            model: $model,
        );

        return PublicationAiTranslatedPublicationData::fromArray($response->toArray());
    }
}
