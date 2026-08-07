<?php

declare(strict_types=1);

namespace Init\Photon\Sdk;

if (! class_exists(__NAMESPACE__.'\\Aggregate', false)) {
    class_alias(\Init\Photon\VersionedState\Aggregate::class, __NAMESPACE__.'\\Aggregate');
}
