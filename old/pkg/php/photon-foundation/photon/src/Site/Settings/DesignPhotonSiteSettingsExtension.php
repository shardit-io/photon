<?php

namespace Init\Photon\Site\Settings;

use Init\Photon\Site\Contracts\PhotonSiteSettingsExtension;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceStore;
use Init\Settings\Support\SettingsMutationService;
use Init\Settings\Support\SettingsPayload;
use Init\Settings\Support\SettingsProjectionSource;

class DesignPhotonSiteSettingsExtension implements PhotonSiteSettingsExtension
{
    public function __construct(
        protected PhotonWorkspaceStore $workspaceStore,
        protected SettingsProjectionSource $settings,
        protected SettingsMutationService $mutations,
    ) {
    }

    public function key(): string
    {
        return 'design';
    }

    /**
     * @return array<string, string>
     */
    public function resolve(PhotonWorkspace $workspace): array
    {
        if (! $workspace->isDefault()) {
            return SettingsPayload::normalizeDesign([
                ...$this->defaults(),
                ...array_filter(
                    $this->workspaceStore->get($workspace, 'site-setting:' . $this->key()) ?? [],
                    static fn (mixed $value): bool => is_string($value),
                ),
            ]);
        }

        return SettingsPayload::normalizeDesign($this->settings->resolveSection($this->key()));
    }

    public function persist(PhotonWorkspace $workspace, mixed $value): void
    {
        if (! is_array($value)) {
            return;
        }

        if (! $workspace->isDefault()) {
            $this->workspaceStore->put($workspace, 'site-setting:' . $this->key(), [
                ...$this->defaults(),
                ...array_filter(
                    $value,
                    static fn (mixed $candidate): bool => is_string($candidate),
                ),
            ]);

            return;
        }

        $this->mutations->saveDefaultSection($this->key(), [
            ...$this->defaults(),
            ...array_filter(
                $value,
                static fn (mixed $candidate): bool => is_string($candidate),
            ),
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function defaults(): array
    {
        return [
            'bodyFontFamily' => 'var(--font-display, ui-sans-serif), system-ui, sans-serif',
            'headingFontFamily' => 'var(--font-display, ui-sans-serif), system-ui, sans-serif',
            'backgroundColor' => '#081321',
            'surfaceColor' => '#0f1b2d',
            'textColor' => '#f8fbff',
            'mutedTextColor' => '#94a3b8',
            'accentColor' => '#14b8a6',
            'borderColor' => 'rgba(148, 163, 184, 0.18)',
            'siteMaxWidth' => '1280px',
            'pageGutter' => '24px',
            'sectionGap' => '32px',
            'radius' => '24px',
            'headerOffset' => '0px',
        ];
    }

}
