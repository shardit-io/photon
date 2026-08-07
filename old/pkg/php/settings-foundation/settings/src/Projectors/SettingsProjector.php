<?php

declare(strict_types=1);

namespace Init\Settings\Projectors;

use DateTimeImmutable;
use DateTimeZone;
use Init\Photon\VersionedState\Async\AsyncProjector;
use Init\Photon\VersionedState\ProjectorContext;
use Init\Settings\Events\SettingsCorrected;
use Init\Settings\Events\SettingsLegacyImported;
use Init\Settings\Events\SettingsSaved;
use Init\Settings\Events\SettingsStateRestored;
use Init\Settings\Models\SettingsView;
use Init\Settings\Support\SettingsPayload;

final class SettingsProjector extends AsyncProjector
{
    public function __construct(
        private readonly ProjectorContext $projectorContext,
    ) {}

    protected function applySettingsLegacyImported(SettingsLegacyImported $event): void
    {
        $this->persist(
            settingsId: $event->settingsId,
            payload: $event->payload,
            aggregateVersion: $this->aggregateVersion(),
            schemaVersion: $event::schemaVersion(),
        );
    }

    protected function applySettingsSaved(SettingsSaved $event): void
    {
        $record = SettingsView::query()->find($event->settingsId);
        $schemaVersion = $record === null ? 0 : (int) $record->schema_version;

        $this->persist(
            settingsId: $event->settingsId,
            payload: $event->payload,
            aggregateVersion: $this->aggregateVersion(),
            schemaVersion: max($schemaVersion, $event::schemaVersion()),
            createdAt: $record?->created_at,
        );
    }

    protected function applySettingsStateRestored(SettingsStateRestored $event): void
    {
        $record = SettingsView::query()->find($event->settingsId);
        $schemaVersion = $record === null ? 0 : (int) $record->schema_version;

        $this->persist(
            settingsId: $event->settingsId,
            payload: $event->payload,
            aggregateVersion: $this->aggregateVersion(),
            schemaVersion: max($schemaVersion, $event::schemaVersion()),
            createdAt: $record?->created_at,
        );
    }

    protected function applySettingsCorrected(SettingsCorrected $event): void
    {
        $record = SettingsView::query()->find($event->settingsId);

        if ($record === null) {
            return;
        }

        if ((int) $record->current_aggregate_version !== $event->correctedAggregateVersion) {
            return;
        }

        $this->persist(
            settingsId: $event->settingsId,
            payload: $event->replacementPayload,
            aggregateVersion: (int) $record->current_aggregate_version,
            schemaVersion: max((int) $record->schema_version, $event::schemaVersion()),
            createdAt: $record->created_at,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function persist(
        string $settingsId,
        array $payload,
        int $aggregateVersion,
        int $schemaVersion,
        mixed $createdAt = null,
    ): void {
        $timestamp = $this->timestamp();

        SettingsView::query()->updateOrCreate(
            ['id' => $settingsId],
            [
                'payload' => SettingsPayload::normalize($payload),
                'current_aggregate_version' => $aggregateVersion,
                'schema_version' => $schemaVersion,
                'created_at' => $createdAt ?? $timestamp,
                'updated_at' => $timestamp,
            ],
        );
    }

    private function aggregateVersion(): int
    {
        $dispatch = $this->projectorContext->currentDispatch()
            ?? throw new \LogicException('SettingsProjector requires a dispatch context.');

        return $dispatch->aggregateVersion;
    }

    private function timestamp(): string
    {
        $dispatch = $this->projectorContext->currentDispatch();
        $recordedAt = $dispatch === null
            ? new DateTimeImmutable('now', new DateTimeZone('UTC'))
            : $dispatch->recordedAt;

        return $recordedAt->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }
}
