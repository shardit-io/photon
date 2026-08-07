<?php

namespace Init\Photon\Pages\Registry;

use Init\Photon\Pages\Contracts\PhotonPageSettingsExtension;
use Init\Photon\Pages\Support\PhotonPageRuntime;

class PhotonPageSettingsExtensionRegistry
{
    /**
     * @var array<int, PhotonPageSettingsExtension>
     */
    protected array $extensions = [];

    public function register(PhotonPageSettingsExtension $extension): void
    {
        $this->extensions[] = $extension;
    }

    /**
     * @return array<int, PhotonPageSettingsExtension>
     */
    public function all(): array
    {
        return $this->extensions;
    }

    /**
     * @return array<string, mixed>
     */
    public function resolve(PhotonPageRuntime $page, array $scopes): array
    {
        $values = [];

        foreach ($scopes as $scope) {
            foreach ($this->all() as $extension) {
                if (! $extension->supportsScope($page, (string) $scope)) {
                    continue;
                }

                $resolved = $extension->resolve($page, (string) $scope);

                if ($resolved === null) {
                    continue;
                }

                $values[(string) $scope] ??= [];
                $values[(string) $scope][$extension->key()] = $resolved;
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    public function persist(PhotonPageRuntime $page, array $settings): void
    {
        foreach ($settings as $scope => $scopeSettings) {
            if (! is_array($scopeSettings)) {
                continue;
            }

            foreach ($this->all() as $extension) {
                if (! $extension->supportsScope($page, (string) $scope)) {
                    continue;
                }

                if (! array_key_exists($extension->key(), $scopeSettings)) {
                    continue;
                }

                $extension->persist($page, (string) $scope, $scopeSettings[$extension->key()]);
            }
        }
    }
}
