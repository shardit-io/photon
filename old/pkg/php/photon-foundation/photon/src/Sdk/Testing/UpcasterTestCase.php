<?php

declare(strict_types=1);

namespace Init\Photon\Sdk\Testing;

if (! class_exists(__NAMESPACE__.'\\UpcasterTestCase', false)) {
    class_alias(\Init\Photon\VersionedState\Testing\UpcasterTestCase::class, __NAMESPACE__.'\\UpcasterTestCase');
}
