<?php

declare(strict_types=1);

namespace Tests\Feature\Photon\VersionedState\Temporal\PhpStan;

use Init\Photon\PhpStan\Rules\NoExternalCallWithoutReplayCheck;
use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures\BadReplayGuardActivity;
use Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures\BadReplayGuardSaga;
use Tests\Feature\Photon\VersionedState\Temporal\PhpStan\Fixtures\FakePropertyReplayGuardSaga;

/**
 * @extends RuleTestCase<NoExternalCallWithoutReplayCheck>
 */
final class NoExternalCallWithoutReplayCheckTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new NoExternalCallWithoutReplayCheck;
    }

    public function test_guarded_saga_and_activity_pass(): void
    {
        $this->analyse(
            [
                __DIR__.'/Fixtures/GoodReplayGuardSaga.php',
                __DIR__.'/Fixtures/GoodReplayGuardActivity.php',
                __DIR__.'/Fixtures/WorkflowMethod.php',
            ],
            [],
        );
    }

    public function test_missing_replay_guards_fail(): void
    {
        $this->analyse(
            [
                __DIR__.'/Fixtures/BadReplayGuardSaga.php',
                __DIR__.'/Fixtures/BadReplayGuardActivity.php',
                __DIR__.'/Fixtures/FakePropertyReplayGuardSaga.php',
                __DIR__.'/Fixtures/WorkflowMethod.php',
            ],
            [
                [
                    sprintf(
                        'Saga workflow %s::run() must short-circuit on %s::isReplaying() before side effects.',
                        BadReplayGuardSaga::class,
                        ReplayContext::class,
                    ),
                    13,
                ],
                [
                    sprintf(
                        'Saga workflow %s::run() must short-circuit on %s::isReplaying() before side effects.',
                        FakePropertyReplayGuardSaga::class,
                        ReplayContext::class,
                    ),
                    17,
                ],
                [
                    sprintf(
                        'PhotonActivity %s::charge() must begin with %s::assert(...) before external calls.',
                        BadReplayGuardActivity::class,
                        AssertNoSideEffectsDuringReplay::class,
                    ),
                    11,
                ],
                [
                    sprintf(
                        'PhotonActivity %s::notify() must begin with %s::assert(...) before external calls.',
                        BadReplayGuardActivity::class,
                        AssertNoSideEffectsDuringReplay::class,
                    ),
                    16,
                ],
            ],
        );
    }
}
