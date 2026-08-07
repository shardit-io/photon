<?php

declare(strict_types=1);

namespace Init\Photon\Sdk;

if (! class_exists(__NAMESPACE__.'\\CorrectionEvent', false)) {
    class_alias(\Init\Photon\VersionedState\CorrectionEvent::class, __NAMESPACE__.'\\CorrectionEvent');
}
