<?php

declare(strict_types=1);

namespace Init\Photon\Sdk;

if (! class_exists(__NAMESPACE__.'\\CommandBus', false)) {
    class_alias(\Init\Photon\VersionedState\CommandBus::class, __NAMESPACE__.'\\CommandBus');
}
