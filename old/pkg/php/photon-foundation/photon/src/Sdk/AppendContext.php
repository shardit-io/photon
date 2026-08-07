<?php

declare(strict_types=1);

namespace Init\Photon\Sdk;

if (! class_exists(__NAMESPACE__.'\\AppendContext', false)) {
    class_alias(\Init\Photon\VersionedState\AppendContext::class, __NAMESPACE__.'\\AppendContext');
}
