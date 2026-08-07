<?php

declare(strict_types=1);

namespace Init\PublicationVectorIndexing\ReadBarriers;

use Illuminate\Database\ConnectionInterface;
use Init\Photon\Jobs\DrainEventOutbox;
use Init\Photon\VersionedState\Async\ReadBarrier;
use Init\PublicationVectorIndexing\Models\PublicationSearchDocument;
use Init\PublicationVectorIndexing\Projectors\PublicationSearchProjector;

final class PublicationSearchReadBarrier implements ReadBarrier
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function surface(): string
    {
        return 'publication.search';
    }

    public function hasSatisfied(mixed $subject, string $lastRecordedEventId): bool
    {
        $context = $this->normalizeSubject($subject);
        $eventRow = $this->db->table('photon_events')
            ->where('event_id', $lastRecordedEventId)
            ->first(['aggregate_id', 'aggregate_version']);

        if ($eventRow === null || (string) $eventRow->aggregate_id !== $context['id']) {
            return false;
        }

        $document = PublicationSearchDocument::query()->find($context['id']);

        if ($context['expect_deleted']) {
            return $document === null;
        }

        return $document instanceof PublicationSearchDocument
            && (int) $document->aggregate_version >= (int) $eventRow->aggregate_version;
    }

    public function catchUp(mixed $subject, string $lastRecordedEventId): void
    {
        $context = $this->normalizeSubject($subject);

        DrainEventOutbox::dispatchSync(
            limit: (int) config('photon.versioned_state.async.drain_job_limit', 100),
            projectors: [PublicationSearchProjector::class],
            untilEventId: $lastRecordedEventId,
            aggregateIds: [$context['id']],
        );
    }

    /**
     * @return array{id:string, expect_deleted:bool}
     */
    private function normalizeSubject(mixed $subject): array
    {
        if (! is_array($subject)) {
            throw new \InvalidArgumentException('publication.search expects an array subject.');
        }

        $id = isset($subject['id']) ? trim((string) $subject['id']) : '';

        if ($id === '') {
            throw new \InvalidArgumentException('publication.search requires a non-empty [id] subject value.');
        }

        return [
            'id' => $id,
            'expect_deleted' => (bool) ($subject['expect_deleted'] ?? false),
        ];
    }
}
