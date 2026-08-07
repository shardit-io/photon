<?php

namespace Init\PublicationAi\Data;

readonly class PublicationAiTranslationSectionData
{
    public function __construct(
        public string $title,
        public string $body,
    ) {
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            title: trim((string) ($data['title'] ?? '')),
            body: trim((string) ($data['body'] ?? '')),
        );
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'body' => $this->body,
        ];
    }
}
