<?php

namespace Init\Photon\Contracts;

interface PhotonIntegration
{
    public function module(): string;

    public function label(): string;

    /**
     * @return array<int, array<string, mixed>>
     */
    public function blocks(): array;
}
