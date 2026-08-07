<?php

declare(strict_types=1);

namespace Init\Publication\Support;

use Init\Publication\Aggregates\Publication;

final class PublicationCorrectionCache
{
    /** @var array<string, Publication> */
    private array $aggregates = [];

    public function remember(string $eventId, Publication $aggregate): void
    {
        $this->aggregates[$eventId] = $aggregate;
    }

    public function pull(string $eventId): ?Publication
    {
        $aggregate = $this->aggregates[$eventId] ?? null;

        unset($this->aggregates[$eventId]);

        return $aggregate;
    }
}
