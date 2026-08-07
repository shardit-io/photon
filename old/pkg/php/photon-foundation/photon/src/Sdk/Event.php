<?php

declare(strict_types=1);

namespace Init\Photon\Sdk;

if (! class_exists(__NAMESPACE__.'\\Event', false)) {
    class_alias(\Init\Photon\VersionedState\Event::class, __NAMESPACE__.'\\Event');
}
