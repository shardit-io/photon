<?php

declare(strict_types=1);

namespace Init\Settings\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\EventMetadata;
use Init\Photon\VersionedState\EventStore;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Events\SettingsLegacyImported;
use Init\Settings\Support\SettingsProjectionSource;

final class ImportLegacySettingsCommand extends Command
{
    protected $signature = 'settings:import-legacy';

    protected $description = 'Import photon_site_settings and settings_locales into the event-sourced Settings stream.';

    public function __construct(
        private readonly SettingsProjectionSource $source,
        private readonly EventStore $events,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $existing = DB::table(EventStore::TABLE)
            ->where('aggregate_type', Settings::TYPE)
            ->where('aggregate_id', Settings::DEFAULT_ID)
            ->exists();

        if ($existing) {
            $this->error('The singleton settings stream is already initialized; legacy import is one-shot only.');

            return self::FAILURE;
        }

        try {
            $payload = $this->source->legacyPayloadOrFail();
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $event = new SettingsLegacyImported(
            settingsId: Settings::DEFAULT_ID,
            payload: $payload,
            metadata: new EventMetadata(
                isLegacy: true,
                legacySource: 'photon_site_settings,settings_locales',
                importedAt: now()->toDateTimeImmutable(),
                originalRecordId: Settings::DEFAULT_ID,
                actor: 'System',
            ),
        );

        $this->events->append(
            $event,
            Settings::TYPE,
            Settings::DEFAULT_ID,
            0,
        );

        $this->info('Legacy settings imported into the event-sourced Settings stream.');

        return self::SUCCESS;
    }
}
