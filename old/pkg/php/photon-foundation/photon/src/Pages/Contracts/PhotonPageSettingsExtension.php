<?php

namespace Init\Photon\Pages\Contracts;

use Init\Photon\Pages\Support\PhotonPageRuntime;

interface PhotonPageSettingsExtension
{
    public function key(): string;

    public function supportsScope(PhotonPageRuntime $page, string $scope): bool;

    public function resolve(PhotonPageRuntime $page, string $scope): mixed;

    public function persist(PhotonPageRuntime $page, string $scope, mixed $value): void;
}
