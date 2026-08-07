<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

final class SagaSkipCompensation extends \RuntimeException
{
    public function __construct(
        \Throwable $reason,
    ) {
        parent::__construct('Saga requested retry without compensation.', 0, $reason);
    }

    public function reason(): \Throwable
    {
        $reason = $this->getPrevious();

        if (! $reason instanceof \Throwable) {
            throw new \LogicException('SagaSkipCompensation requires an underlying reason.');
        }

        return $reason;
    }
}
