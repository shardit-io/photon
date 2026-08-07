<?php

namespace Init\PublicationAi\Data;

readonly class PublicationAiParametersData
{
    /**
     * @param array<int, string> $seoKeywords
     * @param array<int, string> $constraints
     */
    public function __construct(
        public string $locale,
        public string $temperament,
        public string $tone,
        public ?string $brandVoice,
        public ?string $audience,
        public ?string $objective,
        public int $targetWordCount,
        public int $desiredSectionCount,
        public bool $includeIntroduction,
        public bool $includeConclusion,
        public ?string $callToAction,
        public array $seoKeywords,
        public array $constraints,
        public ?string $sourceNotes,
        public ?string $additionalInstructions,
        public string $outlineTarget,
        public string $sectionTarget,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            locale: (string) ($data['locale'] ?? config('publication-ai.defaults.locale', 'ru')),
            temperament: (string) ($data['temperament'] ?? 'balanced'),
            tone: (string) ($data['tone'] ?? ''),
            brandVoice: filled($data['brand_voice'] ?? null) ? (string) $data['brand_voice'] : null,
            audience: filled($data['audience'] ?? null) ? (string) $data['audience'] : null,
            objective: filled($data['objective'] ?? null) ? (string) $data['objective'] : null,
            targetWordCount: max(300, (int) ($data['target_word_count'] ?? 1600)),
            desiredSectionCount: max(3, min(12, (int) ($data['desired_section_count'] ?? 6))),
            includeIntroduction: (bool) ($data['include_introduction'] ?? true),
            includeConclusion: (bool) ($data['include_conclusion'] ?? true),
            callToAction: filled($data['call_to_action'] ?? null) ? (string) $data['call_to_action'] : null,
            seoKeywords: array_values(array_filter(
                array_map(static fn (mixed $item): string => trim((string) $item), (array) ($data['seo_keywords'] ?? [])),
                static fn (string $item): bool => $item !== '',
            )),
            constraints: array_values(array_filter(
                array_map(static fn (mixed $item): string => trim((string) $item), (array) ($data['constraints'] ?? [])),
                static fn (string $item): bool => $item !== '',
            )),
            sourceNotes: filled($data['source_notes'] ?? null) ? (string) $data['source_notes'] : null,
            additionalInstructions: filled($data['additional_instructions'] ?? null) ? (string) $data['additional_instructions'] : null,
            outlineTarget: (string) ($data['outline_target'] ?? config('publication-ai.defaults.outline_target', 'openai:gpt-5.4-mini')),
            sectionTarget: (string) ($data['section_target'] ?? config('publication-ai.defaults.section_target', 'openai:gpt-5.4-mini')),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'locale' => $this->locale,
            'temperament' => $this->temperament,
            'tone' => $this->tone,
            'brand_voice' => $this->brandVoice,
            'audience' => $this->audience,
            'objective' => $this->objective,
            'target_word_count' => $this->targetWordCount,
            'desired_section_count' => $this->desiredSectionCount,
            'include_introduction' => $this->includeIntroduction,
            'include_conclusion' => $this->includeConclusion,
            'call_to_action' => $this->callToAction,
            'seo_keywords' => $this->seoKeywords,
            'constraints' => $this->constraints,
            'source_notes' => $this->sourceNotes,
            'additional_instructions' => $this->additionalInstructions,
            'outline_target' => $this->outlineTarget,
            'section_target' => $this->sectionTarget,
        ];
    }
}
