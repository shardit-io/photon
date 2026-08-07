<?php

declare(strict_types=1);

namespace Init\Settings\Aggregates;

use Init\Photon\VersionedState\Aggregate;
use Init\Settings\Events\SettingsCorrected;
use Init\Settings\Events\SettingsLegacyImported;
use Init\Settings\Events\SettingsSaved;
use Init\Settings\Events\SettingsStateRestored;
use Init\Settings\Support\SettingsPayload;

final class Settings extends Aggregate
{
    public const TYPE = 'settings';

    public const DEFAULT_ID = '11111111-1111-7111-8111-111111111111';

    /**
     * @var array<int, array<string, mixed>>
     */
    private array $timeline = [];

    /**
     * @var array<string, mixed>
     */
    private array $payload = [];

    private bool $exists = false;

    public static function reconstitute(iterable $events): self
    {
        $aggregate = new self;

        foreach ($events as $event) {
            $aggregate->apply($event);
        }

        return $aggregate;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        return $this->payload;
    }

    public function exists(): bool
    {
        return $this->exists;
    }

    protected function applySettingsLegacyImported(SettingsLegacyImported $event): void
    {
        $this->storeSnapshot($this->version() + 1, $event->payload);
    }

    protected function applySettingsSaved(SettingsSaved $event): void
    {
        $this->storeSnapshot($this->version() + 1, $event->payload);
    }

    protected function applySettingsStateRestored(SettingsStateRestored $event): void
    {
        $this->storeSnapshot($this->version() + 1, $event->payload);
    }

    protected function applySettingsCorrected(SettingsCorrected $event): void
    {
        $this->timeline[$event->correctedAggregateVersion] = SettingsPayload::normalize($event->replacementPayload);
        $this->payload = $this->latestSnapshot();
        $this->exists = $this->payload !== [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function storeSnapshot(int $aggregateVersion, array $payload): void
    {
        $this->timeline[$aggregateVersion] = SettingsPayload::normalize($payload);
        $this->payload = $this->timeline[$aggregateVersion];
        $this->exists = true;
    }

    /**
     * @return array<string, mixed>
     */
    private function latestSnapshot(): array
    {
        if ($this->timeline === []) {
            return [];
        }

        ksort($this->timeline);

        return $this->timeline[array_key_last($this->timeline)] ?? [];
    }
}
