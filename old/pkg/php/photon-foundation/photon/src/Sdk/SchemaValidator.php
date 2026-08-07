<?php

declare(strict_types=1);

namespace Init\Photon\Sdk;

if (! class_exists(__NAMESPACE__.'\\SchemaValidator', false)) {
    class_alias(\Init\Photon\VersionedState\Validation\SharedValidator::class, __NAMESPACE__.'\\SchemaValidator');
}
