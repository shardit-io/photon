<?php

declare(strict_types=1);

namespace Init\Settings\Filament\Pages;

use Filament\Resources\Pages\EditRecord;
use Init\Photon\Filament\Concerns\DispatchesEventSourcedMutations;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Filament\SettingsResource;
use Init\Settings\Models\SettingsView;
use Init\Settings\Support\SettingsMutationService;
use Init\Settings\Support\SettingsPayload;

final class EditSettings extends EditRecord
{
    use DispatchesEventSourcedMutations;

    protected static string $resource = SettingsResource::class;

    protected static ?string $title = 'Settings';

    public function mount(int|string $record = Settings::DEFAULT_ID): void
    {
        $this->ensureRecordExists();

        parent::mount($record);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $payload = is_array($data['payload'] ?? null)
            ? $data['payload']
            : SettingsPayload::defaults();

        return [
            'payload_json' => json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
    }

    protected function getRedirectUrl(): ?string
    {
        return static::getResource()::getUrl('edit');
    }

    private function ensureRecordExists(): void
    {
        if (SettingsView::query()->find(Settings::DEFAULT_ID) !== null) {
            return;
        }

        app(SettingsMutationService::class)->saveDefault(SettingsPayload::defaults());
    }
}
