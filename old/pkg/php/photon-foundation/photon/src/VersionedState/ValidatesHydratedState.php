<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

interface ValidatesHydratedState
{
    public function assertHydratedState(): void;
}
