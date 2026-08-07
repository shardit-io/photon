<?php

declare(strict_types=1);

namespace Init\Settings\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Init\Settings\Aggregates\Settings;
use Init\Settings\Models\LocaleSetting;
use Init\Settings\Models\SettingsView;

final class SettingsProjectionSource
{
    public function __construct(
        private readonly LocaleRegistry $locales,
    ) {}

    public function view(): ?SettingsView
    {
        if (! class_exists(SettingsView::class) || ! Schema::hasTable('settings_views')) {
            return null;
        }

        return SettingsView::query()->find(Settings::DEFAULT_ID);
    }

    /**
     * @return array<string, mixed>
     */
    public function resolvePayload(): array
    {
        $view = $this->view();

        if ($view !== null && is_array($view->payload)) {
            return SettingsPayload::normalize($view->payload, $this->locales->fallbackDefinitions());
        }

        return $this->legacyPayload();
    }

    /**
     * @return array<string, mixed>
     */
    public function legacyPayload(): array
    {
        return SettingsPayload::normalize([
            'design' => $this->legacySection('design'),
            'interactionSurfaces' => $this->legacySection('interactionSurfaces'),
            'interactions' => $this->legacySection('interactions'),
            'componentLibrary' => $this->legacySection('componentLibrary'),
            'locales' => [
                'items' => $this->legacyLocales(),
            ],
        ], $this->locales->fallbackDefinitions());
    }

    /**
     * @return array<string, mixed>
     */
    public function legacyPayloadOrFail(): array
    {
        if (! Schema::hasTable('photon_site_settings')) {
            throw new \RuntimeException('Legacy source table [photon_site_settings] is missing.');
        }

        if (! Schema::hasTable((new LocaleSetting)->getTable())) {
            throw new \RuntimeException('Legacy source table [settings_locales] is missing.');
        }

        return $this->legacyPayload();
    }

    public function resolveSection(string $key): mixed
    {
        $payload = $this->resolvePayload();

        return $payload[$key] ?? SettingsPayload::defaults($this->locales->fallbackDefinitions())[$key] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    private function legacySection(string $key): array
    {
        if (! Schema::hasTable('photon_site_settings')) {
            return [];
        }

        $payload = DB::table('photon_site_settings')
            ->where('setting_key', $key)
            ->value('payload');

        if (is_string($payload)) {
            $decoded = json_decode($payload, true);

            return is_array($decoded) ? $decoded : [];
        }

        return is_array($payload) ? $payload : [];
    }

    /**
     * @return array<int, array{code: string, label: string, status: string, isDefault: bool, sortOrder: int}>
     */
    private function legacyLocales(): array
    {
        if (! Schema::hasTable((new LocaleSetting)->getTable())) {
            return $this->locales->fallbackDefinitions();
        }

        $rows = LocaleSetting::query()
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get()
            ->map(fn (LocaleSetting $locale): array => [
                'code' => (string) $locale->code,
                'label' => (string) $locale->label,
                'status' => $locale->status->value,
                'isDefault' => (bool) $locale->is_default,
                'sortOrder' => (int) $locale->sort_order,
            ])
            ->all();

        return SettingsPayload::normalizeLocales($rows, $this->locales->fallbackDefinitions());
    }
}
