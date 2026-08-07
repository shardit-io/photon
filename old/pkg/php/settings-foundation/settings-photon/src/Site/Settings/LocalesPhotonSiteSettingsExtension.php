<?php

namespace Init\SettingsPhoton\Site\Settings;

use Init\Settings\Support\LocaleRegistry;
use Init\Settings\Support\SettingsMutationService;
use Init\Settings\Support\SettingsProjectionSource;
use Init\Photon\Site\Contracts\PhotonSiteSettingsExtension;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceStore;

class LocalesPhotonSiteSettingsExtension implements PhotonSiteSettingsExtension
{
    public function __construct(
        protected LocaleRegistry $localeRegistry,
        protected PhotonWorkspaceStore $workspaceStore,
        protected SettingsProjectionSource $settings,
        protected SettingsMutationService $mutations,
    ) {
    }

    public function key(): string
    {
        return 'locales';
    }

    public function resolve(PhotonWorkspace $workspace): array
    {
        if (! $workspace->isDefault()) {
            return [
                'items' => $this->workspaceStore->get($workspace, 'site-setting:' . $this->key())['items']
                    ?? $this->localeRegistry->all(),
            ];
        }

        return [
            'items' => $this->settings->resolveSection($this->key())['items']
                ?? $this->localeRegistry->all(),
        ];
    }

    public function persist(PhotonWorkspace $workspace, mixed $value): void
    {
        if (! is_array($value)) {
            return;
        }

        $items = $value['items'] ?? null;

        if (! is_array($items)) {
            return;
        }

        if (! $workspace->isDefault()) {
            $this->workspaceStore->put($workspace, 'site-setting:' . $this->key(), [
                'items' => array_values($items),
            ]);

            return;
        }

        $this->mutations->saveDefaultSection($this->key(), [
            'items' => array_values($items),
        ]);
    }
}
