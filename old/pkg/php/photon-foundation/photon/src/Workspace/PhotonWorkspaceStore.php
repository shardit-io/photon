<?php

namespace Init\Photon\Workspace;

use Illuminate\Support\Facades\Schema;
use Init\Photon\Workspace\Models\PhotonWorkspaceValue;

class PhotonWorkspaceStore
{
    public function __construct(
        protected PhotonWorkspaceVersioningBridge $versioningBridge,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(PhotonWorkspace $workspace, string $key): ?array
    {
        if ($this->versioningBridge->usesProfileVersioning($workspace)) {
            return $this->versioningBridge->getValue($workspace, $key);
        }

        if ($workspace->isDefault() || ! Schema::hasTable('photon_workspace_values')) {
            return null;
        }

        /** @var PhotonWorkspaceValue|null $record */
        $record = PhotonWorkspaceValue::query()
            ->where('workspace_key', $workspace->scopeKey())
            ->where('data_key', $key)
            ->first();

        return is_array($record?->payload) ? $record->payload : null;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function allForPrefix(PhotonWorkspace $workspace, string $prefix): array
    {
        if ($this->versioningBridge->usesProfileVersioning($workspace)) {
            return $this->versioningBridge->allForPrefix($workspace, $prefix);
        }

        if ($workspace->isDefault() || ! Schema::hasTable('photon_workspace_values')) {
            return [];
        }

        return PhotonWorkspaceValue::query()
            ->where('workspace_key', $workspace->scopeKey())
            ->where('data_key', 'like', $prefix . '%')
            ->get()
            ->mapWithKeys(static function (PhotonWorkspaceValue $record): array {
                return [$record->data_key => is_array($record->payload) ? $record->payload : []];
            })
            ->all();
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function put(PhotonWorkspace $workspace, string $key, array $payload): void
    {
        if ($this->versioningBridge->usesProfileVersioning($workspace)) {
            $this->versioningBridge->putValue($workspace, $key, $payload);

            return;
        }

        if ($workspace->isDefault() || ! Schema::hasTable('photon_workspace_values')) {
            return;
        }

        PhotonWorkspaceValue::query()->updateOrCreate(
            [
                'workspace_key' => $workspace->scopeKey(),
                'data_key' => $key,
            ],
            [
                'payload' => $payload,
            ],
        );
    }
}
