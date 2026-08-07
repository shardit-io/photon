<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Testing\Support;

use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithAggregate;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithCorrections;
use Tests\TestCase;

abstract class CorrectionScenarioTestCase extends TestCase
{
    use InteractsWithAggregate;
    use InteractsWithCorrections;

    protected function setUp(): void
    {
        parent::setUp();

        app()->instance(PhotonAuthorizer::class, new class implements PhotonAuthorizer
        {
            public function canManage(Request $request, string $documentKey): bool
            {
                return true;
            }
        });
        app()->instance(PhotonMutationAccess::class, new class implements PhotonMutationAccess
        {
            public function authorize(string $documentKey): string
            {
                return 'generated-test-actor';
            }
        });
    }

    protected function tearDown(): void
    {
        $this->releaseAggregateScenarioClock();
        parent::tearDown();
    }
}
