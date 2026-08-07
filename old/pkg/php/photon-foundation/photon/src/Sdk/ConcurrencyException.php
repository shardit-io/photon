<?php

declare(strict_types=1);

namespace Init\Photon\Sdk;

if (! class_exists(__NAMESPACE__.'\\ConcurrencyException', false)) {
    class_alias(\Init\Photon\VersionedState\ConcurrencyException::class, __NAMESPACE__.'\\ConcurrencyException');
}
