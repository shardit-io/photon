<?php

declare(strict_types=1);

namespace Init\Photon\Sdk\Testing;

use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithAggregate;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithCorrections;

if (class_exists(\Tests\TestCase::class)) {
    abstract class CorrectionTestCase extends \Tests\TestCase
    {
        use InteractsWithAggregate;
        use InteractsWithCorrections;

        protected function setUp(): void
        {
            parent::setUp();
            $this->registerSdkTestingAccess();
        }

        protected function tearDown(): void
        {
            $this->releaseAggregateScenarioClock();
            parent::tearDown();
        }

        private function registerSdkTestingAccess(): void
        {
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
    }
} else {
    abstract class CorrectionTestCase extends LaravelTestCase
    {
        use InteractsWithAggregate;
        use InteractsWithCorrections;

        protected function setUp(): void
        {
            parent::setUp();
            $this->registerSdkTestingAccess();
        }

        protected function tearDown(): void
        {
            $this->releaseAggregateScenarioClock();
            parent::tearDown();
        }

        private function registerSdkTestingAccess(): void
        {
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
    }
}
