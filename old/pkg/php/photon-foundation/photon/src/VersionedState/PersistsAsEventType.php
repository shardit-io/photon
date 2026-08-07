<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState;

interface PersistsAsEventType
{
    public function persistedEventType(): string;
}
