<?php

namespace Init\Photon\Site\Settings;

use Init\Photon\Site\Contracts\PhotonSiteSettingsExtension;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceStore;
use Init\Settings\Support\SettingsMutationService;
use Init\Settings\Support\SettingsPayload;
use Init\Settings\Support\SettingsProjectionSource;

class InteractionSurfacesPhotonSiteSettingsExtension implements PhotonSiteSettingsExtension
{
    public function __construct(
        protected PhotonWorkspaceStore $workspaceStore,
        protected SettingsProjectionSource $settings,
        protected SettingsMutationService $mutations,
    ) {
    }

    public function key(): string
    {
        return 'interactionSurfaces';
    }

    /**
     * @return array{instances: array<string, mixed>, intents: array<string, mixed>, toastTemplates: array<string, mixed>}
     */
    public function resolve(PhotonWorkspace $workspace): array
    {
        if (! $workspace->isDefault()) {
            return SettingsPayload::normalizeInteractionSurfaces(
                $this->workspaceStore->get($workspace, 'site-setting:' . $this->key()) ?? [],
            );
        }

        return SettingsPayload::normalizeInteractionSurfaces($this->settings->resolveSection($this->key()));
    }

    public function persist(PhotonWorkspace $workspace, mixed $value): void
    {
        if (! is_array($value)) {
            return;
        }

        $payload = SettingsPayload::normalizeInteractionSurfaces($value);

        if (! $workspace->isDefault()) {
            $this->workspaceStore->put($workspace, 'site-setting:' . $this->key(), $payload);

            return;
        }

        $this->mutations->saveDefaultSection($this->key(), $payload);
    }

    /**
     * @return array{instances: array<string, mixed>, intents: array<string, mixed>, toastTemplates: array<string, mixed>}
     */
    protected function defaults(): array
    {
        return [
            'instances' => [],
            'intents' => [],
            'toastTemplates' => [],
        ];
    }

}
