<?php

namespace Init\PublicationAi\Data;

readonly class PublicationAiTranslatedPublicationData
{
    /**
     * @param array<int, PublicationAiTranslationSectionData> $sections
     */
    public function __construct(
        public string $title,
        public ?string $excerpt,
        public array $sections,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            title: trim((string) ($data['title'] ?? '')),
            excerpt: filled($data['excerpt'] ?? null) ? trim((string) $data['excerpt']) : null,
            sections: array_values(array_map(
                static fn (array $section): PublicationAiTranslationSectionData => PublicationAiTranslationSectionData::fromArray($section),
                array_values(array_filter((array) ($data['sections'] ?? []), 'is_array')),
            )),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'sections' => array_map(
                static fn (PublicationAiTranslationSectionData $section): array => $section->toArray(),
                $this->sections,
            ),
        ];
    }
}
