<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Async;

interface ReadBarrier
{
    public function surface(): string;

    public function hasSatisfied(mixed $subject, string $lastRecordedEventId): bool;

    public function catchUp(mixed $subject, string $lastRecordedEventId): void;
}
