<?php

namespace Init\Photon\Site\Services;

use Init\Photon\Data\PhotonDocumentData;
use Init\Photon\Site\Registry\PhotonSiteFrameRegionRegistry;
use Init\Photon\Site\Registry\PhotonSiteSettingsExtensionRegistry;
use Init\Photon\Storage\PhotonDocumentStore;
use Init\Photon\Workspace\PhotonWorkspace;
use Init\Photon\Workspace\PhotonWorkspaceContext;
use Init\Settings\Support\SettingsMutationService;

class PhotonSiteManager
{
    public function __construct(
        protected PhotonDocumentStore $documentStore,
        protected PhotonSiteFrameRegionRegistry $siteFrameRegionRegistry,
        protected PhotonSiteSettingsExtensionRegistry $siteSettingsExtensionRegistry,
        protected PhotonWorkspaceContext $workspaceContext,
        protected SettingsMutationService $settingsMutationService,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function resolve(?PhotonWorkspace $workspace = null): array
    {
        $workspace ??= $this->workspaceContext->current();
        $regions = [];

        foreach ($this->siteFrameRegionRegistry->all() as $region) {
            $document = $this->documentStore->find($region->documentKey(), workspace: $workspace)
                ?? $region->fallbackDocument();

            $regions[$region->key()] = [
                'key' => $region->key(),
                'label' => $region->label(),
                'order' => $region->order(),
                'lockedOnCanvas' => $region->lockedOnCanvas(),
                'document' => $document->toArray(),
            ];
        }

        return [
            'settings' => $this->siteSettingsExtensionRegistry->resolve($workspace),
            'regions' => $regions,
        ];
    }

    /**
     * @param array<string, mixed> $site
     * @return array<string, mixed>
     */
    public function save(array $site = [], ?PhotonWorkspace $workspace = null): array
    {
        $workspace ??= $this->workspaceContext->current();
        $settings = $site['settings'] ?? null;
        $regions = $site['regions'] ?? null;

        if (is_array($settings)) {
            if ($workspace->isDefault()) {
                $this->settingsMutationService->saveDefault($settings);
            } else {
                $this->siteSettingsExtensionRegistry->persist($workspace, $settings);
            }
        }

        if (is_array($regions)) {
            foreach ($regions as $key => $payload) {
                if (! is_array($payload)) {
                    continue;
                }

                $region = $this->siteFrameRegionRegistry->find((string) $key);

                if ($region === null || ! is_array($payload['document'] ?? null)) {
                    continue;
                }

                $document = PhotonDocumentData::createFromPayload($payload['document']);
                $this->documentStore->save($region->documentKey(), $document, workspace: $workspace);
            }
        }

        return $this->resolve($workspace);
    }
}
