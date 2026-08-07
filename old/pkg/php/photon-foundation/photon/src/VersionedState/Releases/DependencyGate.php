<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Releases;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

final class DependencyGate
{
    public function __construct(
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @param  list<string>  $dependsOnReleaseIds
     */
    public function assertNoSelfDependency(string $releaseId, array $dependsOnReleaseIds): void
    {
        if (in_array($releaseId, $dependsOnReleaseIds, true)) {
            throw new \LogicException('A release cannot depend on itself.');
        }
    }

    /**
     * @param  list<string>  $dependsOnReleaseIds
     */
    public function assertReferencedReleasesExist(array $dependsOnReleaseIds): void
    {
        if ($dependsOnReleaseIds === []) {
            return;
        }

        $existing = $this->connection()->table('releases')
            ->whereIn('id', $dependsOnReleaseIds)
            ->pluck('id')
            ->map(static fn (mixed $value): string => (string) $value)
            ->all();

        $missing = array_values(array_diff($dependsOnReleaseIds, $existing));

        if ($missing === []) {
            return;
        }

        throw new \LogicException(sprintf(
            'Release dependencies do not exist: %s.',
            implode(', ', $missing),
        ));
    }

    public function assertPublishable(Release $release): void
    {
        $dependsOnReleaseIds = $release->dependsOnReleaseIds();

        if ($dependsOnReleaseIds === []) {
            return;
        }

        $rows = $this->connection()->table('releases')
            ->whereIn('id', $dependsOnReleaseIds)
            ->get(['id', 'status']);

        $statuses = [];

        foreach ($rows as $row) {
            $statuses[(string) $row->id] = (string) $row->status;
        }

        $missing = array_values(array_diff($dependsOnReleaseIds, array_keys($statuses)));
        $unpublished = array_values(array_filter(
            $dependsOnReleaseIds,
            static fn (string $releaseId): bool => ($statuses[$releaseId] ?? null) !== Release::STATUS_PUBLISHED,
        ));

        if ($missing === [] && $unpublished === []) {
            return;
        }

        $parts = [];

        if ($missing !== []) {
            $parts[] = 'missing: '.implode(', ', $missing);
        }

        if ($unpublished !== []) {
            $parts[] = 'not published: '.implode(', ', $unpublished);
        }

        throw new \LogicException(sprintf(
            'Release dependencies must be published before publishing [%s] (%s).',
            $release->name(),
            implode('; ', $parts),
        ));
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
