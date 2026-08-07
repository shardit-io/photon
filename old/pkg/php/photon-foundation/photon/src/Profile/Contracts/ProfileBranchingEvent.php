<?php

declare(strict_types=1);

namespace Init\Photon\Profile\Contracts;

interface ProfileBranchingEvent
{
    public function branchName(): string;

    public function sourceRevisionId(): string;

    /**
     * @return array<string, mixed>
     */
    public function actor(): array;
}
