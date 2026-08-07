<?php

declare(strict_types=1);

use Init\Photon\PhpStan\Rules\ReplaySafetyInspector;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\ParserFactory;

it('recognizes the required replay guard at the start of a saga workflow entrypoint', function (): void {
    $method = parseClassMethod(<<<'PHP'
<?php

use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

final class ExampleSaga extends Saga
{
    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): void
    {
        if (app(ReplayContext::class)->isReplaying()) {
            return;
        }

        $this->ship($start);
    }
}
PHP);

    expect((new ReplaySafetyInspector)->hasSagaReplayGuard($method))->toBeTrue();
});

it('rejects saga entrypoints that start side effects before the replay guard', function (): void {
    $method = parseClassMethod(<<<'PHP'
<?php

use Init\Photon\VersionedState\ReplayContext;
use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

final class ExampleSaga extends Saga
{
    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): void
    {
        $this->ship($start);

        if (app(ReplayContext::class)->isReplaying()) {
            return;
        }
    }
}
PHP);

    expect((new ReplaySafetyInspector)->hasSagaReplayGuard($method))->toBeFalse();
});

it('rejects property-based replay guards when the inspected property is not proven to be ReplayContext', function (): void {
    $method = parseClassMethod(<<<'PHP'
<?php

use Init\Photon\VersionedState\Sagas\Saga;
use Init\Photon\VersionedState\Sagas\SagaStart;
use Init\Photon\VersionedState\Temporal\WorkflowContext;
use Init\Photon\VersionedState\Temporal\WorkflowMethod;

final class ExampleSaga extends Saga
{
    #[WorkflowMethod]
    public function run(WorkflowContext $context, SagaStart $start): void
    {
        if ($this->fakeReplay->isReplaying()) {
            return;
        }

        $this->ship($start);
    }
}
PHP);

    expect((new ReplaySafetyInspector)->hasSagaReplayGuard($method))->toBeFalse();
});

it('recognizes activity methods that assert replay safety before outbound work', function (): void {
    $method = parseClassMethod(<<<'PHP'
<?php

use Init\Photon\VersionedState\Temporal\PhotonActivity;
use Init\Photon\VersionedState\Testing\AssertNoSideEffectsDuringReplay;

final class ChargePaymentActivity extends PhotonActivity
{
    public function charge(string $orderId): void
    {
        AssertNoSideEffectsDuringReplay::assert('no replay');
        $this->gateway->charge($orderId);
    }
}
PHP);

    expect((new ReplaySafetyInspector)->hasActivityReplayAssertion($method))->toBeTrue();
});

it('rejects activity methods that perform outbound work without the assertion-first pattern', function (): void {
    $method = parseClassMethod(<<<'PHP'
<?php

use Init\Photon\VersionedState\Temporal\PhotonActivity;

final class ChargePaymentActivity extends PhotonActivity
{
    public function charge(string $orderId): void
    {
        $this->gateway->charge($orderId);
    }
}
PHP);

    expect((new ReplaySafetyInspector)->hasActivityReplayAssertion($method))->toBeFalse();
});

function parseClassMethod(string $code): ClassMethod
{
    $parser = (new ParserFactory)->createForNewestSupportedVersion();
    $statements = $parser->parse($code);

    if ($statements === null) {
        throw new RuntimeException('Parser returned no statements.');
    }

    foreach ($statements as $statement) {
        if (! $statement instanceof Class_) {
            continue;
        }

        foreach ($statement->getMethods() as $method) {
            return $method;
        }
    }

    throw new RuntimeException('Expected a class method fixture.');
}
