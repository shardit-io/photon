<?php

declare(strict_types=1);

namespace Init\Photon\Sdk;

if (! class_exists(__NAMESPACE__.'\\EventMetadata', false)) {
    class_alias(\Init\Photon\VersionedState\EventMetadata::class, __NAMESPACE__.'\\EventMetadata');
}
