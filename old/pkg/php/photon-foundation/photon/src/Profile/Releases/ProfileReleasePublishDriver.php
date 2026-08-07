<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Releases;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventStore;
use Init\Photon\VersionedState\Releases\ReleasedAggregate;
use Init\Photon\VersionedState\Releases\ReleasePublishDriver;
use Init\Photon\VersionedState\Releases\ReleasePublishManifestEntry;

final class ProfileReleasePublishDriver implements ReleasePublishDriver
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly EventStore $events,
    ) {}

    public function publish(
        string $releaseId,
        ReleasedAggregate $aggregate,
        int $releaseVersion,
        ?DateTimeImmutable $publishedAt = null,
    ): ReleasePublishManifestEntry {
        $preview = $this->connection()->table('photon_profile_release_previews')
            ->where('release_id', $releaseId)
            ->where('profile_id', $aggregate->aggregateId)
            ->first();

        if ($preview === null) {
            throw new \LogicException(sprintf(
                'Missing profile release preview for release [%s] and profile [%s].',
                $releaseId,
                $aggregate->aggregateId,
            ));
        }

        $profile = $this->decodeMap($preview->profile ?? null);
        $payload = $this->decodeMap($preview->release_payload ?? null);
        $timestamp = $publishedAt ?? $this->parseTimestamp($preview->recorded_at ?? null);
        $timestampString = $this->formatTimestamp($timestamp);
        $importedAt = $this->parseTimestamp($preview->imported_at ?? null);
        $current = $this->connection()->table('photon_profile_views')
            ->where('id', $aggregate->aggregateId)
            ->first(['created_at']);
        $liveVersionBefore = $this->events->lockAndReadVersion($aggregate->aggregateType, $aggregate->aggregateId);

        $this->connection()->table('photon_profile_views')->updateOrInsert(
            ['id' => $aggregate->aggregateId],
            [
                'key' => $this->nullableString($profile['key'] ?? null),
                'name' => $this->stringOrDefault($profile['name'] ?? null, 'Profile'),
                'status' => $this->stringOrDefault($profile['status'] ?? null, 'draft'),
                'active_branch' => $this->stringOrDefault($preview->branch_name ?? null, 'main'),
                'main_branch_locked' => (bool) ($profile['main_branch_locked'] ?? false),
                'source' => $this->encodeJson(is_array($profile['source'] ?? null) ? $profile['source'] : ['type' => 'blank']),
                'meta' => $this->encodeJson(is_array($profile['meta'] ?? null) ? $profile['meta'] : []),
                'latest_revision_id' => $this->nullableString($preview->head_revision_id ?? null),
                'latest_branch_name' => $this->nullableString($preview->branch_name ?? null),
                'latest_tree' => $this->encodeJson(is_array($payload['tree'] ?? null) ? $payload['tree'] : []),
                'latest_tree_hash' => $this->stringOrDefault($preview->tree_hash ?? null, ''),
                'latest_recorded_at' => $timestampString,
                'latest_imported_at' => $this->formatTimestamp($importedAt),
                'created_at' => is_string($current?->created_at ?? null) ? $current->created_at : $timestampString,
                'updated_at' => $timestampString,
            ],
        );

        return new ReleasePublishManifestEntry(
            aggregateType: $aggregate->aggregateType,
            aggregateId: $aggregate->aggregateId,
            releaseVersion: $releaseVersion,
            liveVersionBefore: $liveVersionBefore,
            liveVersionAfter: $liveVersionBefore,
            summary: [
                'branch_name' => (string) ($preview->branch_name ?? 'main'),
                'branch_state' => (string) ($preview->branch_state ?? 'draft'),
                'legacy_branch_id' => (string) ($preview->legacy_branch_id ?? ''),
                'head_revision_id' => (string) ($preview->head_revision_id ?? ''),
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeMap(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    private function parseTimestamp(mixed $value): DateTimeImmutable
    {
        if (is_string($value) && trim($value) !== '') {
            return new DateTimeImmutable($value, new DateTimeZone('UTC'));
        }

        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    private function formatTimestamp(DateTimeImmutable $timestamp): string
    {
        return $timestamp->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    private function stringOrDefault(mixed $value, string $default): string
    {
        return $this->nullableString($value) ?? $default;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function encodeJson(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR);
    }

    private function connection(): ConnectionInterface
    {
        return DB::connection($this->db->getName());
    }
}
