<?php

declare(strict_types=1);

namespace Init\Settings\Filament\Pages;

use Filament\Notifications\Notification;
use Init\Photon\Filament\Actions\DispatchCommand;
use Init\Photon\Filament\Audit\HistoryTab;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Commands\CorrectSettingsEvent;
use Init\Settings\Commands\RestoreSettingsRevision;
use Init\Settings\Filament\SettingsResource;
use Init\Settings\Models\SettingsView;
use Init\Settings\Support\SettingsMutationService;
use Init\Settings\Support\SettingsPayload;

final class SettingsRevisionHistory extends HistoryTab
{
    protected static string $resource = SettingsResource::class;

    protected static ?string $title = 'Settings history';

    public function mount(int|string|null $record = null): void
    {
        $this->ensureRecordExists();
        parent::mount(Settings::DEFAULT_ID);
    }

    public function restoreRevision(string $revisionEventId): void
    {
        DispatchCommand::run(new RestoreSettingsRevision(
            aggregateId: Settings::DEFAULT_ID,
            revisionEventId: $revisionEventId,
            expectedAggregateVersion: $this->expectedAggregateVersion(),
        ));

        $this->forgetHistoryCache();
        $this->reloadExpectedAggregateVersion($this->settingsRecord());
        Notification::make()->title('Revision restored')->success()->send();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function correctRevision(string $revisionEventId, array $data): void
    {
        $decoded = json_decode((string) ($data['payload_json'] ?? '{}'), true);

        if (! is_array($decoded)) {
            throw new \InvalidArgumentException('Replacement payload JSON must decode to an object.');
        }

        DispatchCommand::run(new CorrectSettingsEvent(
            aggregateId: Settings::DEFAULT_ID,
            correctedEventId: $revisionEventId,
            replacementPayload: $decoded,
            reason: (string) ($data['reason'] ?? ''),
            expectedAggregateVersion: $this->expectedAggregateVersion(),
        ));

        $this->forgetHistoryCache();
        $this->reloadExpectedAggregateVersion($this->settingsRecord());
        Notification::make()->title('Revision corrected')->success()->send();
    }

    private function ensureRecordExists(): void
    {
        if (SettingsView::query()->find(Settings::DEFAULT_ID) !== null) {
            return;
        }

        app(SettingsMutationService::class)->saveDefault(SettingsPayload::defaults());
    }

    private function expectedAggregateVersion(): int
    {
        return $this->currentExpectedAggregateVersion() ?? 0;
    }

    private function settingsRecord(): SettingsView
    {
        return SettingsView::query()->findOrFail(Settings::DEFAULT_ID);
    }
}
