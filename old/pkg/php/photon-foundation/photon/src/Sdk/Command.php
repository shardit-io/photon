<?php

declare(strict_types=1);

namespace Init\Photon\Sdk;

if (! class_exists(__NAMESPACE__.'\\Command', false)) {
    class_alias(\Init\Photon\VersionedState\Command::class, __NAMESPACE__.'\\Command');
}
