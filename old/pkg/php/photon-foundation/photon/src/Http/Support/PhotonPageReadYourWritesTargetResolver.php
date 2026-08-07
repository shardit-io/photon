<?php

declare(strict_types=1);

namespace Init\Photon\Http\Support;

use Illuminate\Database\ConnectionInterface;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Projectors\SettingsProjector;

final class PhotonPageReadYourWritesTargetResolver
{
    private const TOKEN_TABLE = 'photon_page_read_your_writes_tokens';

    private const DOCUMENT_FALLBACK_TABLE = 'photon_page_read_your_writes_document_fallbacks';

    public const DOCUMENT_READ_SURFACE = 'photon.page.resolve.document';

    public const DOCUMENT_BODY_READ_SURFACE = 'photon.page.resolve.document-body';

    public const SITE_SETTINGS_READ_SURFACE = 'photon.page.resolve.site-settings';

    public function __construct(private readonly ConnectionInterface $db)
    {
    }

    /**
     * @return array{id:string, surface:string}|null
     */
    public function resolve(string $lastRecordedEventId, string $path): ?array
    {
        $pathToken = $this->pathScopedTokenTarget($lastRecordedEventId);
        $normalizedPath = $this->normalizePath($path);

        if ($pathToken !== null) {
            return $this->normalizePath((string) ($pathToken->route ?? null)) === $normalizedPath
                ? [
                    'id' => (string) $pathToken->target_aggregate_id,
                    'surface' => (string) $pathToken->surface,
                ]
                : null;
        }

        $compatibilityTarget = $this->pathScopedCompatibilityTarget($lastRecordedEventId);

        if ($compatibilityTarget !== null) {
            return $this->normalizePath($compatibilityTarget['route']) === $normalizedPath
                ? [
                    'id' => $compatibilityTarget['id'],
                    'surface' => $compatibilityTarget['surface'],
                ]
                : null;
        }

        return $this->siteSettingsTokenTarget($lastRecordedEventId);
    }

    private function siteSettingsTarget(string $settingsAggregateId): ?array
    {
        if ($settingsAggregateId !== Settings::DEFAULT_ID) {
            return null;
        }

        return [
            'id' => $settingsAggregateId,
            'surface' => self::SITE_SETTINGS_READ_SURFACE,
        ];
    }

    private function pathScopedTokenTarget(string $lastRecordedEventId): ?object
    {
        return $this->db->table(self::TOKEN_TABLE)
            ->where('event_id', $lastRecordedEventId)
            ->first(['surface', 'target_aggregate_id', 'route']);
    }

    /**
     * @return array{id:string, surface:string, route:string}|null
     */
    private function pathScopedCompatibilityTarget(string $lastRecordedEventId): ?array
    {
        $row = $this->db->table(self::DOCUMENT_FALLBACK_TABLE)
            ->where('event_id', $lastRecordedEventId)
            ->first(['target_aggregate_id', 'route']);

        if ($row === null || ! is_string($row->target_aggregate_id ?? null) || ! is_string($row->route ?? null)) {
            return null;
        }

        return [
            'id' => (string) $row->target_aggregate_id,
            'surface' => self::DOCUMENT_READ_SURFACE,
            'route' => (string) $row->route,
        ];
    }

    /**
     * @return array{id:string, surface:string}|null
     */
    private function siteSettingsTokenTarget(string $lastRecordedEventId): ?array
    {
        $aggregateId = $this->db->table('event_outbox')
            ->where('projector', SettingsProjector::class)
            ->where('event_id', $lastRecordedEventId)
            ->value('aggregate_id');

        return is_string($aggregateId)
            ? $this->siteSettingsTarget($aggregateId)
            : null;
    }

    private function normalizePath(?string $path): string
    {
        $normalized = trim((string) $path);

        if ($normalized === '' || $normalized === '/') {
            return '/';
        }

        $normalized = '/'.ltrim($normalized, '/');

        return rtrim($normalized, '/') ?: '/';
    }
}
