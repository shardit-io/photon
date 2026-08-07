<?php

namespace Init\PublicationAi\Data;

readonly class PublicationAiOutlineSectionData
{
    public function __construct(
        public string $title,
        public string $summary,
        public ?string $goal,
        public int $targetWords,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            title: trim((string) ($data['title'] ?? '')),
            summary: trim((string) ($data['summary'] ?? '')),
            goal: filled($data['goal'] ?? null) ? trim((string) $data['goal']) : null,
            targetWords: max(120, (int) ($data['target_words'] ?? 240)),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'summary' => $this->summary,
            'goal' => $this->goal,
            'target_words' => $this->targetWords,
        ];
    }
}
