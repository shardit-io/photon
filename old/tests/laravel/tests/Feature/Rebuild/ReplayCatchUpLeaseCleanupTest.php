<?php

declare(strict_types=1);

namespace Tests\Feature\Rebuild;

use Tests\Support\IsolatedJsonScriptRunner;
use Tests\TestCase;

final class ReplayCatchUpLeaseCleanupTest extends TestCase
{
    public function test_replay_catch_up_releases_leases_and_rejects_invalid_throttle_paths(): void
    {
        $result = IsolatedJsonScriptRunner::run(
            'tests/Support/Rebuild/replay_catch_up_lease_cleanup_runner.php',
            [
                'APP_ENV' => 'local',
                'PHOTON_TEST_SCOPE_TOKEN' => '',
            ],
        );

        self::assertSame(0, $result['success_exit']);
        self::assertSame('caught_up', $result['success_phase']);
        self::assertNull($result['success_lease_owner']);
        self::assertNull($result['success_lease_expires_at']);

        self::assertSame(1, $result['stalled_exit']);
        self::assertSame('alarmed', $result['stalled_phase']);
        self::assertStringContainsString('stopped decreasing', $result['stalled_alarm_reason']);
        self::assertNull($result['stalled_lease_owner']);
        self::assertNull($result['stalled_lease_expires_at']);

        self::assertSame(1, $result['throwing_exit']);
        self::assertSame('prepared', $result['throwing_phase']);
        self::assertNull($result['throwing_lease_owner']);
        self::assertNull($result['throwing_lease_expires_at']);

        self::assertSame(1, $result['duration_exit']);
        self::assertSame('alarmed', $result['duration_phase']);
        self::assertStringContainsString('maximum duration', $result['duration_alarm_reason']);
        self::assertNull($result['duration_lease_owner']);
        self::assertNull($result['duration_lease_expires_at']);

        self::assertSame(\LogicException::class, $result['mutex_exception_class']);
        self::assertStringContainsString('currently acquiring the bulk-throttle lease', $result['mutex_exception_message']);
        self::assertNull($result['mutex_first_lease_owner']);
        self::assertNull($result['mutex_second_lease_owner']);

        self::assertSame(\LogicException::class, $result['driver_exception_class']);
        self::assertStringContainsString('requires the pgsql driver', $result['driver_exception_message']);
    }
}
