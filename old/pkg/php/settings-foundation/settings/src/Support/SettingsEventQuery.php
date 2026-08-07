<?php

declare(strict_types=1);

namespace Init\Settings\Support;

use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventStore;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Events\SettingsLegacyImported;
use Init\Settings\Events\SettingsSaved;
use Init\Settings\Events\SettingsStateRestored;
use Init\Settings\Models\SettingsView;

final class SettingsEventQuery
{
    /**
     * @var list<class-string>
     */
    public const CORRECTABLE_EVENT_TYPES = [
        SettingsLegacyImported::class,
        SettingsSaved::class,
        SettingsStateRestored::class,
    ];

    /**
     * @var list<class-string>
     */
    public const RESTORABLE_EVENT_TYPES = [
        SettingsLegacyImported::class,
        SettingsSaved::class,
        SettingsStateRestored::class,
    ];

    /**
     * @return array<string, mixed>
     */
    public function editorState(SettingsView $record): array
    {
        return [
            'expected_aggregate_version' => (int) ($record->current_aggregate_version ?? 0),
            'baseline_event_id' => $this->latestEventId((string) $record->getKey()),
            'comparison_surface' => 'current',
            'version_context' => 'current',
        ];
    }

    public function latestEventId(string $settingsId): ?string
    {
        $eventId = $this->liveEventsQuery($settingsId)
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->value('event_id');

        return is_string($eventId) && $eventId !== '' ? $eventId : null;
    }

    public function correctionTarget(string $settingsId, string $eventId): ?object
    {
        return $this->liveEventsQuery($settingsId)
            ->where('event_id', $eventId)
            ->first(['event_id', 'event_type', 'aggregate_version']);
    }

    /**
     * @return array<string, mixed>
     */
    public function payloadAtEvent(string $settingsId, string $eventId): array
    {
        $row = $this->liveEventsQuery($settingsId)
            ->where('event_id', $eventId)
            ->first(['event_type', 'payload']);

        if ($row === null) {
            throw new \LogicException(sprintf('Settings revision [%s] does not exist.', $eventId));
        }

        $payload = $this->decodeJson($row->payload);

        return SettingsPayload::normalize(
            is_array($payload['replacementPayload'] ?? null)
                ? $payload['replacementPayload']
                : (array) ($payload['payload'] ?? []),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function historyRows(string $settingsId, int $limit = 100): array
    {
        return $this->liveEventsQuery($settingsId)
            ->orderByDesc('recorded_at')
            ->orderByDesc('event_id')
            ->limit($limit)
            ->get()
            ->map(function (object $row): array {
                $metadata = $this->decodeJson($row->metadata);
                $payload = $this->decodeJson($row->payload);
                $eventType = (string) $row->event_type;

                return [
                    'key' => (string) $row->event_id,
                    'event_id' => (string) $row->event_id,
                    'event_type' => $eventType,
                    'label' => self::labelForHistoryEvent($eventType),
                    'aggregate_version' => (int) $row->aggregate_version,
                    'recorded_at' => (string) $row->recorded_at,
                    'actor' => $this->actorLabelFromMetadata($metadata),
                    'corrects_event_id' => $metadata['corrects_event_id'] ?? null,
                    'restored_from' => $metadata['restored_from'] ?? null,
                    'is_restorable' => in_array($eventType, self::RESTORABLE_EVENT_TYPES, true),
                    'is_correctable' => in_array($eventType, self::CORRECTABLE_EVENT_TYPES, true),
                    'payload' => is_array($payload['replacementPayload'] ?? null)
                        ? $payload['replacementPayload']
                        : (array) ($payload['payload'] ?? []),
                    'payload_json' => json_encode(
                        is_array($payload['replacementPayload'] ?? null)
                            ? $payload['replacementPayload']
                            : (array) ($payload['payload'] ?? []),
                        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
                    ),
                ];
            })
            ->all();
    }

    private function liveEventsQuery(string $settingsId)
    {
        return DB::table(EventStore::TABLE)
            ->where('aggregate_type', Settings::TYPE)
            ->where('aggregate_id', $settingsId)
            ->whereNull('release_id');
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : [];
    }

    public static function labelForHistoryEvent(string $eventType): string
    {
        return match ($eventType) {
            SettingsLegacyImported::class => 'Legacy imported',
            SettingsSaved::class => 'Settings saved',
            SettingsStateRestored::class => 'Revision restored',
            default => class_basename($eventType),
        };
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function actorLabelFromMetadata(array $metadata): ?string
    {
        $actor = $metadata['actor'] ?? null;

        if (! is_string($actor) || $actor === '') {
            return null;
        }

        $decoded = json_decode($actor, true);

        if (is_array($decoded)) {
            return $decoded['label'] ?? $decoded['id'] ?? null;
        }

        return $actor;
    }
}
