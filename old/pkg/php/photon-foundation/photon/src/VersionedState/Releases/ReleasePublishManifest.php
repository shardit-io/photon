<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

final class ReleasePublishManifest
{
    /**
     * @param  list<ReleasePublishManifestEntry>  $entries
     */
    public function __construct(
        public readonly array $entries = [],
    ) {}

    /**
     * @return list<ReleasePublishManifestEntry>
     */
    public function entries(): array
    {
        return $this->entries;
    }

    public function isEmpty(): bool
    {
        return $this->entries === [];
    }

    /**
     * @return array{entries: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'entries' => array_map(
                static fn (ReleasePublishManifestEntry $entry): array => $entry->toArray(),
                $this->entries,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        $entries = [];

        foreach (($payload['entries'] ?? []) as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $entries[] = ReleasePublishManifestEntry::fromArray($entry);
        }

        return new self($entries);
    }
}
