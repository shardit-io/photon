<?php

declare(strict_types=1);

namespace Init\Photon\VersionedState\Operations;

use Init\Photon\VersionedState\Command;

abstract class BulkOperationCommand extends Command
{
    public function __construct()
    {
        parent::__construct();
    }

    abstract public function operationKind(): string;

    abstract public function reversibility(): Reversibility;

    /**
     * @return array<string, mixed>
     */
    public function operationParameters(): array
    {
        return [];
    }

    /**
     * @return array<string, mixed>
     */
    public function reversibilityContext(): array
    {
        return [];
    }

    /**
     * @return list<string>
     */
    public function operationAuthorizationDocumentKeys(): array
    {
        return [];
    }

    /**
     * @return iterable<int|string, mixed>
     */
    abstract public function items(): iterable;

    abstract public function itemKey(mixed $item): string;

    abstract public function commandForItem(mixed $item): Command;
}
