<?php

declare(strict_types=1);

use Init\Photon\VersionedState\Testing\UpcasterTestCase;
use Tests\Feature\Photon\VersionedState\Fixtures\ProfileV1ToV2Upcaster;

uses(UpcasterTestCase::class);

it('asserts a v1 -> v2 hop via the foundation helper', function (): void {
    $this->assertUpcasts(
        upcaster: new ProfileV1ToV2Upcaster,
        fromVersion: 1,
        input: ['profileId' => 'p-1', 'name' => 'Ada'],
        expected: ['profileId' => 'p-1', 'displayName' => 'Ada'],
    );
});
