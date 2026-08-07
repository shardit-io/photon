<?php

declare(strict_types=1);

namespace Init\Photon\Filament\InlineEdit;

use RuntimeException;

final class InlineEditNotSupportedException extends RuntimeException
{
    public static function forColumn(string $ownerClass, string $column): self
    {
        return new self(sprintf(
            'Inline editing is disabled for [%s::%s]. Declare an InlineEditCommand mapping to opt in.',
            $ownerClass,
            $column,
        ));
    }
}
