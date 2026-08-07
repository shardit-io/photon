<?php

declare(strict_types=1);

namespace Init\Photon\Sdk;

if (! class_exists(__NAMESPACE__.'\\EventStore', false)) {
    class_alias(\Init\Photon\VersionedState\EventStore::class, __NAMESPACE__.'\\EventStore');
}
