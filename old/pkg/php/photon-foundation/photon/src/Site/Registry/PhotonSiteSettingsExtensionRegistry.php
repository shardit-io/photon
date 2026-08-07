<?php

namespace Init\Photon\Site\Registry;

use Init\Photon\Site\Contracts\PhotonSiteSettingsExtension;
use Init\Photon\Workspace\PhotonWorkspace;

class PhotonSiteSettingsExtensionRegistry
{
    /**
     * @var array<int, PhotonSiteSettingsExtension>
     */
    protected array $extensions = [];

    public function register(PhotonSiteSettingsExtension $extension): void
    {
        $this->extensions[] = $extension;
    }

    /**
     * @return array<int, PhotonSiteSettingsExtension>
     */
    public function all(): array
    {
        return $this->extensions;
    }

    /**
     * @return array<string, mixed>
     */
    public function resolve(PhotonWorkspace $workspace): array
    {
        $values = [];

        foreach ($this->all() as $extension) {
            $resolved = $extension->resolve($workspace);

            if ($resolved === null) {
                continue;
            }

            if (
                is_array($resolved)
                && isset($values[$extension->key()])
                && is_array($values[$extension->key()])
            ) {
                $values[$extension->key()] = [
                    ...$values[$extension->key()],
                    ...$resolved,
                ];

                continue;
            }

            $values[$extension->key()] = $resolved;
        }

        return $values;
    }

    /**
     * @param array<string, mixed> $settings
     */
    public function persist(PhotonWorkspace $workspace, array $settings): void
    {
        foreach ($this->all() as $extension) {
            if (! array_key_exists($extension->key(), $settings)) {
                continue;
            }

            $extension->persist($workspace, $settings[$extension->key()]);
        }
    }
}
