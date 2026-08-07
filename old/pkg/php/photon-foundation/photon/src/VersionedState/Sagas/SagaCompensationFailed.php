<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Sagas;

final class SagaCompensationFailed extends \RuntimeException
{
    public function __construct(
        public readonly string $stepName,
        \Throwable $reason,
    ) {
        $message = trim($reason->getMessage()) !== ''
            ? trim($reason->getMessage())
            : 'Unknown compensation failure.';

        parent::__construct(
            sprintf('Saga compensation failed during step "%s": %s', $stepName, $message),
            0,
            $reason,
        );
    }
}
