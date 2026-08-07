<?php

namespace Init\PublicationAi\Actions;

use Illuminate\Support\Str;
use Init\PublicationAi\Data\PublicationAiParametersData;
use Init\PublicationAi\Enums\PublicationAiGenerationStatus;
use Init\PublicationAi\Enums\PublicationAiSectionStatus;
use Init\PublicationAi\Models\PublicationAiGenerationSection;
use Init\PublicationAi\Support\PublicationAiConfig;
use Init\PublicationAi\Support\PublicationAiPromptFactory;
use Init\PublicationAi\Support\PublicationAiUsageCalculator;
use Laravel\Ai\Streaming\Events\TextDelta;
use Throwable;

use function Laravel\Ai\agent;

class GeneratePublicationAiSectionAction
{
    public function __construct(
        protected PublicationAiPromptFactory $prompts,
        protected PublicationAiConfig $config,
        protected PublicationAiUsageCalculator $usageCalculator,
        protected AppendPublicationAiSectionStreamAction $appendStream,
        protected FinalizePublicationAiGenerationAction $finalize,
    ) {
    }

    public function handle(PublicationAiGenerationSection $section, string $mode = 'regenerate', ?string $comment = null): PublicationAiGenerationSection
    {
        $section->loadMissing('generation.publication', 'generation.sections');

        $generation = $section->generation;
        $parameters = PublicationAiParametersData::fromArray($generation->parameters ?? []);
        $sectionTarget = $generation->section_target ?: $parameters->sectionTarget;

        $section->forceFill([
            'status' => PublicationAiSectionStatus::GENERATING,
            'body' => null,
            'error' => null,
            'started_at' => now(),
            'completed_at' => null,
            'failed_at' => null,
        ])->save();

        $generation->forceFill([
            'status' => PublicationAiGenerationStatus::GENERATING_SECTIONS,
            'error' => null,
            'failed_at' => null,
            'completed_at' => null,
        ])->save();

        try {
            $response = agent(
                instructions: $this->prompts->sectionInstructions(),
            )->stream(
                prompt: $this->prompts->makeSectionPrompt($generation, $section, $mode, $comment),
                provider: $this->config->provider($sectionTarget),
                model: $this->config->model($sectionTarget),
            );

            $buffer = '';
            $body = '';

            foreach ($response as $event) {
                if (! $event instanceof TextDelta) {
                    continue;
                }

                $body .= $event->delta;
                $buffer .= $event->delta;

                if (mb_strlen($buffer) >= 400 || str_contains($buffer, "\n\n")) {
                    $this->appendStream->handle($section, $buffer);
                    $buffer = '';
                }
            }

            if ($buffer !== '') {
                $this->appendStream->handle($section, $buffer);
            }
        } catch (Throwable $e) {
            $section->forceFill([
                'status' => PublicationAiSectionStatus::FAILED,
                'error' => Str::limit($e->getMessage(), 65000, ''),
                'failed_at' => now(),
            ])->save();

            $generation->forceFill([
                'status' => PublicationAiGenerationStatus::FAILED,
                'error' => $e->getMessage(),
                'failed_at' => now(),
            ])->save();

            throw $e;
        }

        $section->forceFill([
            'status' => PublicationAiSectionStatus::COMPLETED,
            'body' => trim($body),
            'usage' => $this->usageCalculator->usageToArray($response->usage),
            'costs' => $this->usageCalculator->estimate($sectionTarget, $response->usage),
            'completed_at' => now(),
            'error' => null,
        ])->save();

        $this->finalize->handle($generation->fresh('sections'));

        return $section->fresh();
    }
}
