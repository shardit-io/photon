<?php

declare(strict_types=1);

namespace Init\Photon\Sdk\Testing;

use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Http\Request;
use Init\Photon\Contracts\PhotonAuthorizer;
use Init\Photon\Contracts\PhotonMutationAccess;
use Init\Photon\VersionedState\Testing\Concerns\InteractsWithProjection;

if (class_exists(\Tests\TestCase::class)) {
    abstract class ProjectionTestCase extends \Tests\TestCase
    {
        use InteractsWithProjection;

        protected function setUp(): void
        {
            parent::setUp();
            $this->registerSdkTestingAccess();
        }

        protected function tearDown(): void
        {
            $this->releaseProjectionScenarioClock();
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
    abstract class ProjectionTestCase extends LaravelTestCase
    {
        use InteractsWithProjection;

        protected function setUp(): void
        {
            parent::setUp();
            $this->registerSdkTestingAccess();
        }

        protected function tearDown(): void
        {
            $this->releaseProjectionScenarioClock();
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
