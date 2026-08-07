<?php

namespace Init\PublicationAi\Data;

readonly class PublicationAiOutlineData
{
    /**
     * @param array<int, PublicationAiOutlineSectionData> $sections
     * @param array<int, string> $seoKeywords
     */
    public function __construct(
        public string $title,
        public ?string $excerpt,
        public array $sections,
        public array $seoKeywords,
    ) {
    }

    /**
     * @param array<string, mixed>|null $data
     */
    public static function fromArray(?array $data): self
    {
        $data ??= [];

        return new self(
            title: trim((string) ($data['title'] ?? '')),
            excerpt: filled($data['excerpt'] ?? null) ? trim((string) $data['excerpt']) : null,
            sections: array_values(array_map(
                static fn (array $section): PublicationAiOutlineSectionData => PublicationAiOutlineSectionData::fromArray($section),
                array_values(array_filter((array) ($data['sections'] ?? []), 'is_array')),
            )),
            seoKeywords: array_values(array_filter(
                array_map(static fn (mixed $item): string => trim((string) $item), (array) ($data['seo_keywords'] ?? [])),
                static fn (string $item): bool => $item !== '',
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
                static fn (PublicationAiOutlineSectionData $section): array => $section->toArray(),
                $this->sections,
            ),
            'seo_keywords' => $this->seoKeywords,
        ];
    }
}
