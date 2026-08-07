<?php

use Illuminate\Support\Facades\DB;
use Init\Photon\VersionedState\CommandBus;
use Init\Photon\VersionedState\EventStore;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Commands\CorrectSettingsEvent;
use Init\Settings\Commands\RestoreSettingsRevision;
use Init\Settings\Commands\SaveSettings;
use Init\Settings\Events\SettingsLegacyImported;
use Init\Settings\Models\SettingsView;
use Init\Settings\Support\SettingsEventQuery;
use Init\Settings\Support\SettingsPayload;

it('imports legacy settings into the singleton event-sourced projection and rejects reruns', function (): void {
    DB::table('photon_site_settings')->delete();
    DB::table('settings_locales')->delete();

    DB::table('photon_site_settings')->insert([
        [
            'setting_key' => 'design',
            'payload' => json_encode([
                'backgroundColor' => '#102030',
                'accentColor' => '#ff9900',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'setting_key' => 'interactionSurfaces',
            'payload' => json_encode([
                'instances' => [
                    'auth:default' => [
                        'id' => 'auth:default',
                        'definitionId' => 'auth.dialog',
                    ],
                ],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    DB::table('settings_locales')->insert([
        [
            'code' => 'ru',
            'label' => 'Russian',
            'status' => 'active',
            'is_default' => true,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'code' => 'en',
            'label' => 'English',
            'status' => 'draft',
            'is_default' => false,
            'sort_order' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $this->artisan('settings:import-legacy')
        ->assertSuccessful();

    $view = SettingsView::query()->findOrFail(Settings::DEFAULT_ID);

    expect($view->current_aggregate_version)->toBe(0)
        ->and($view->payload['design']['backgroundColor'] ?? null)->toBe('#102030')
        ->and($view->payload['interactionSurfaces']['instances']['auth:default']['definitionId'] ?? null)->toBe('auth.dialog')
        ->and($view->payload['locales']['items'][0]['code'] ?? null)->toBe('ru');

    $event = DB::table(EventStore::TABLE)
        ->where('aggregate_type', Settings::TYPE)
        ->where('aggregate_id', Settings::DEFAULT_ID)
        ->first();

    expect($event)->not->toBeNull()
        ->and($event->event_type ?? null)->toBe(SettingsLegacyImported::class);

    $metadata = json_decode((string) ($event->metadata ?? '{}'), true);

    expect($metadata['is_legacy'] ?? null)->toBeTrue()
        ->and($metadata['legacy_source'] ?? null)->toBe('photon_site_settings,settings_locales');

    $this->artisan('settings:import-legacy')
        ->assertFailed();
});

it('projects save, correction, and restore flows onto settings_views', function (): void {
    $bus = app(CommandBus::class);
    $base = SettingsPayload::defaults();

    $bus->dispatch(new SaveSettings(
        aggregateId: Settings::DEFAULT_ID,
        payload: $base,
        expectedAggregateVersion: 0,
    ));

    $createdEventId = DB::table(EventStore::TABLE)
        ->where('aggregate_type', Settings::TYPE)
        ->where('aggregate_id', Settings::DEFAULT_ID)
        ->where('event_type', \Init\Settings\Events\SettingsSaved::class)
        ->orderBy('recorded_at')
        ->orderBy('event_id')
        ->value('event_id');

    $updated = SettingsPayload::merge($base, [
        'design' => [
            'backgroundColor' => '#ffeecc',
            'accentColor' => '#cc3300',
        ],
    ]);

    $bus->dispatch(new SaveSettings(
        aggregateId: Settings::DEFAULT_ID,
        payload: $updated,
        expectedAggregateVersion: 1,
    ));

    $latestSavedEvent = DB::table(EventStore::TABLE)
        ->where('aggregate_type', Settings::TYPE)
        ->where('aggregate_id', Settings::DEFAULT_ID)
        ->where('event_type', \Init\Settings\Events\SettingsSaved::class)
        ->orderByDesc('recorded_at')
        ->orderByDesc('event_id')
        ->first(['event_id']);

    $corrected = SettingsPayload::merge($updated, [
        'design' => [
            'backgroundColor' => '#ddeeff',
        ],
    ]);

    $bus->dispatch(new CorrectSettingsEvent(
        aggregateId: Settings::DEFAULT_ID,
        correctedEventId: (string) $latestSavedEvent?->event_id,
        replacementPayload: $corrected,
        reason: 'Fix the imported design palette',
        expectedAggregateVersion: 2,
    ));

    $viewAfterCorrection = SettingsView::query()->findOrFail(Settings::DEFAULT_ID);

    expect($viewAfterCorrection->current_aggregate_version)->toBe(2)
        ->and($viewAfterCorrection->payload['design']['backgroundColor'] ?? null)->toBe('#ddeeff')
        ->and($viewAfterCorrection->payload['design']['accentColor'] ?? null)->toBe('#cc3300');

    $bus->dispatch(new RestoreSettingsRevision(
        aggregateId: Settings::DEFAULT_ID,
        revisionEventId: (string) $createdEventId,
        expectedAggregateVersion: 2,
    ));

    $viewAfterRestore = SettingsView::query()->findOrFail(Settings::DEFAULT_ID);
    $history = app(SettingsEventQuery::class)->historyRows(Settings::DEFAULT_ID);

    expect($viewAfterRestore->current_aggregate_version)->toBe(3)
        ->and($viewAfterRestore->payload['design']['backgroundColor'] ?? null)->toBe($base['design']['backgroundColor'])
        ->and(collect($history)->firstWhere('restored_from', (string) $createdEventId))->not->toBeNull()
        ->and(collect($history)->firstWhere('corrects_event_id', (string) $latestSavedEvent?->event_id))->not->toBeNull();
});
